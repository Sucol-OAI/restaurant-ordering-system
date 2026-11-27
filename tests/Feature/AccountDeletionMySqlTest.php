<?php

use App\Http\Controllers\RestaurantController;
use App\Models\AccountDeletionRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\StaffAccountAccess;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

function isolatedDeletionMysql(): string
{
    $schema = (string) getenv('ACCOUNT_DELETION_TEST_DATABASE');
    if (! preg_match('/\Arestaurant_stage10317_tests_[a-z0-9_]+\z/', $schema)) {
        throw new RuntimeException('Set ACCOUNT_DELETION_TEST_DATABASE to a migrated, isolated deletion-request test schema.');
    }
    config(['database.connections.mysql.url' => null, 'database.connections.mysql.database' => $schema, 'mail.default' => 'log']);
    DB::purge('mysql');
    DB::setDefaultConnection('mysql');
    if (DB::selectOne('SELECT DATABASE() AS current_db')->current_db !== $schema) {
        throw new RuntimeException('Unexpected test connection.');
    }

    return $schema;
}

function deletionToggle(User $actor, User $target, string $expected = 'active'): void
{
    $http = Request::create('/users/'.$target->id.'/toggle', 'PATCH', ['expected_status' => $expected]);
    $http->setUserResolver(fn () => $actor);
    app('redirect')->setSession(app('session')->driver());
    app()->call([app(RestaurantController::class), 'toggleUser'], ['request' => $http, 'user' => $target]);
}

function overlappingDeletionAction(string $schema, string $action, User $actor, ?AccountDeletionRequest $record, User $target): Process
{
    $code = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $db = Illuminate\Support\Facades\DB::connection();
        if ($db->getDriverName() !== 'mysql' || !preg_match('/\Arestaurant_stage10317_tests_[a-z0-9_]+\z/', $db->getDatabaseName())) {
            exit(2);
        }
        $db->statement('SET SESSION innodb_lock_wait_timeout = 15');
        $actor = App\Models\User::findOrFail((int) $argv[2]);
        $record = App\Models\AccountDeletionRequest::find((int) $argv[3]);
        $target = App\Models\User::findOrFail((int) $argv[4]);
        $service = app(App\Services\AccountDeletionService::class);
        echo 'READY '.$db->selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
        fflush(STDOUT);
        try {
            if ($argv[1] === 'submit') {
                $result = ['status' => $service->submit($actor, 'password', null)->status, 'changed' => true];
            } elseif ($argv[1] === 'toggle') {
                $request = Illuminate\Http\Request::create('/users/'.$target->id.'/toggle', 'PATCH', ['expected_status' => 'active']);
                $request->setUserResolver(fn () => $actor);
                app('redirect')->setSession(app('session')->driver());
                app()->call([app(App\Http\Controllers\RestaurantController::class), 'toggleUser'], ['request' => $request, 'user' => $target]);
                $result = ['status' => $target->fresh()->status, 'changed' => true];
            } else {
                [$state, $changed] = $service->resolve($actor, $record, $argv[1], $argv[1] === 'rejected' ? 'Competing decision.' : null);
                $result = ['status' => $state->status, 'changed' => $changed];
            }
        } catch (Illuminate\Validation\ValidationException $error) {
            $result = ['code' => 422, 'fields' => array_keys($error->errors())];
        } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            $result = ['code' => $error->getStatusCode()];
        }
        echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
        PHP;

    return new Process([PHP_BINARY, '-r', $code, $action, $actor->id, $record?->id ?? 0, $target->id],
        base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $schema, 'DB_URL' => '',
            'MAIL_MAILER' => 'log', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'database', 'QUEUE_CONNECTION' => 'database'], timeout: 45);
}

test('MySQL holds an overlapping contender at the continuity lock and commits only the permitted outcome', function (string $scenario) {
    $schema = isolatedDeletionMysql();
    $database = DB::connection();
    $database->table('users')->where('role', 'admin')->update(['status' => 'inactive']);
    $admin = User::factory()->create(['role' => 'admin']);
    $alternate = User::factory()->create(['role' => 'admin']);
    $manager = User::factory()->create(['role' => 'manager']);
    $owner = User::factory()->create(['remember_token' => 'before-test']);
    $service = app(AccountDeletionService::class);
    $record = in_array($scenario, ['duplicate', 'continuity'], true) ? null : $service->submit($owner, 'password', null);
    [$action, $actor, $target] = match ($scenario) {
        'duplicate' => ['submit', $owner, $owner],
        'withdrawal', 'two-admins', 'independent' => ['approved', $alternate, $owner],
        'rejection' => ['rejected', $alternate, $owner],
        'continuity' => ['toggle', $alternate, $admin],
        'approval-first' => ['toggle', $manager, $owner],
        'rollback' => ['withdrawn', $owner, $owner],
    };

    config(['session.driver' => 'database']);
    $sessionId = 'deletion-race-'.$owner->id;
    $database->table('sessions')->insert(['id' => $sessionId, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
    $revision = (int) $database->table('workspace_revisions')->where('resource', StaffAccountAccess::REVISION)->value('version');
    $jobCount = $database->table('jobs')->count();
    $parentId = (int) $database->selectOne('SELECT CONNECTION_ID() AS id')->id;
    $process = null;

    try {
        $database->beginTransaction();
        $database->table('workspace_revisions')->where('resource', StaffAccountAccess::REVISION)->lockForUpdate()->firstOrFail();
        $process = overlappingDeletionAction($schema, $action, $actor, $record, $target);
        $process->start();
        $childId = awaitMysqlLockWait($database, $parentId);

        switch ($scenario) {
            case 'duplicate':
                $record = $service->submit($owner, 'password', null);
                break;
            case 'withdrawal':
                $service->resolve($owner, $record, 'withdrawn');
                break;
            case 'continuity':
                deletionToggle($admin, $alternate);
                break;
            case 'independent':
                deletionToggle($manager, $owner);
                break;
            default:
                $service->resolve($admin, $record, 'approved');
        }
        if ($scenario === 'rollback') {
            $database->rollBack();
        } else {
            $database->commit();
        }
        expect($process->wait())->toBe(0, $process->getOutput().$process->getErrorOutput());
        $output = preg_split('/\R/', trim($process->getOutput()));
        expect($output[0])->toBe('READY '.$childId)->and($childId)->not->toBe($parentId);
        $result = json_decode(end($output), true, flags: JSON_THROW_ON_ERROR);
        $expected = match ($scenario) {
            'duplicate' => ['code' => 422, 'fields' => ['request']],
            'withdrawal' => ['status' => 'withdrawn', 'changed' => false],
            'rejection', 'two-admins' => ['status' => 'approved', 'changed' => false],
            'continuity' => ['code' => 403],
            'independent' => ['status' => 'rejected', 'changed' => false],
            'approval-first' => ['code' => 409],
            'rollback' => ['status' => 'withdrawn', 'changed' => true],
        };
        expect($result)->toBe($expected)
            ->and((int) $database->table('workspace_revisions')->where('resource', StaffAccountAccess::REVISION)->value('version'))->toBe($revision + 1);

        if ($scenario === 'continuity') {
            expect(User::query()->where('role', 'admin')->where('status', 'active')->count())->toBe(1)
                ->and($admin->fresh()->status)->toBe('active')
                ->and(ActivityLog::query()->where('action', 'staff.deactivated')->where('target_user_id', $alternate->id)->count())->toBe(1);

            return;
        }
        $final = match ($scenario) {
            'duplicate' => 'pending',
            'withdrawal', 'rollback' => 'withdrawn',
            'independent' => 'rejected',
            default => 'approved',
        };
        $inactive = in_array($final, ['approved', 'rejected'], true);
        expect($owner->deletionRequests()->count())->toBe(1)
            ->and($record->fresh()->status)->toBe($final)
            ->and($owner->fresh()->status)->toBe($inactive ? 'inactive' : 'active')
            ->and($database->table('sessions')->where('id', $sessionId)->exists())->toBe(! $inactive)
            ->and($database->table('jobs')->count())->toBe($jobCount + ($final === 'approved' ? 1 : 0))
            ->and(ActivityLog::query()->where('account_deletion_request_id', $record->id)->count())->toBe(match ($scenario) {
                'duplicate' => 1,
                'withdrawal', 'rollback' => 2,
                default => 3,
            });
        expect($database->table('notifications')->where('event_key', 'account-deletion:'.$record->id.':submitted')->count())->toBe(2);
        if ($scenario === 'rollback') {
            expect($record->fresh()->email_state)->toBeNull()->and($owner->fresh()->getRememberToken())->toBe('before-test');
        }
    } finally {
        if ($database->transactionLevel() > 0) {
            $database->rollBack(0);
        }
        if ($process?->isRunning()) {
            $process->stop(1);
        }
        DB::setDefaultConnection('sqlite');
    }
})->with(['duplicate', 'withdrawal', 'rejection', 'two-admins', 'continuity', 'independent', 'approval-first', 'rollback'])
    ->skip(fn () => ! getenv('ACCOUNT_DELETION_TEST_DATABASE'), 'Requires the guarded, migrated MySQL test schema.');

test('MySQL generated uniqueness and restrictive foreign keys protect pending and terminal history', function () {
    isolatedDeletionMysql();
    try {
        $owner = User::factory()->create();
        $reviewer = User::factory()->create(['role' => 'admin']);
        $service = app(AccountDeletionService::class);
        $record = $service->submit($owner, 'password', null);
        expect(fn () => $owner->deletionRequests()->create(['requester_name' => $owner->name, 'requester_role' => $owner->role]))
            ->toThrow(QueryException::class, 'one_pending_deletion_per_requester');
        $service->resolve($reviewer, $record, 'rejected', 'Complete handoff.');
        $replacement = $service->submit($owner, 'password', null);
        expect($record->fresh()->pending_requester_id)->toBeNull()->and($replacement->fresh()->pending_requester_id)->toBe($owner->id);
        expect(fn () => $owner->delete())->toThrow(QueryException::class, 'account_deletion_requests_requester_id_foreign');
        expect(fn () => $reviewer->delete())->toThrow(QueryException::class, 'account_deletion_requests_resolver_id_foreign');
    } finally {
        DB::setDefaultConnection('sqlite');
    }
})->skip(fn () => ! getenv('ACCOUNT_DELETION_TEST_DATABASE'), 'Requires the guarded, migrated MySQL test schema.');
