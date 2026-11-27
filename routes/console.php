<?php

use App\Models\User;
use App\Services\StaffAccountAccess;
use App\Services\TableStatusService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('staff:bootstrap-admin', function (StaffAccountAccess $access): int {
    if (! $this->input->isInteractive() || User::query()->exists()) {
        $this->error('Use an interactive terminal and a migrated database with no staff accounts.');

        return 1;
    }

    $name = $this->ask('Admin name');
    $email = $this->ask('Admin email address');
    $password = $this->secret('New password', false);
    $confirmation = $this->secret('Confirm password', false);
    $validator = Validator::make(['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation], [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255'],
        'password' => ['required', 'string', 'min:12', 'confirmed'],
    ]);
    if ($validator->fails() || strlen($password) > 72) {
        $this->error('Enter a valid name, email, and a matching password of at least 12 characters and at most 72 bytes.');

        return 1;
    }

    $created = $access->transaction(function () use ($name, $email, $password): bool {
        if (User::query()->exists()) {
            return false;
        }

        User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($password), 'role' => 'admin']);

        return true;
    });
    if (! $created) {
        $this->error('A staff account already exists. Manage staff through the application.');

        return 1;
    }

    $this->info('Initial Admin account created.');

    return 0;
})->purpose('Create the initial Admin interactively on a fresh installation');

Artisan::command('tables:reconcile-occupancy {--apply : Save and audit the reconciled states} {--actor= : Active Admin user ID for the audit entries}', function (TableStatusService $statuses): int {
    $actor = null;
    if ($this->option('apply')) {
        $actor = User::query()->where('role', 'admin')->where('status', 'active')->find($this->option('actor'));
        if (! $actor) {
            $this->error('Supply an active Admin user ID with --actor before applying changes.');

            return 1;
        }
    }

    $result = $statuses->reconcile($actor);
    foreach ($result['conflicts'] as $conflict) {
        $this->error($conflict);
    }
    if ($result['conflicts'] !== []) {
        $this->error('Resolve the reported conflicts before applying changes. No tables were updated.');

        return 1;
    }

    foreach ($result['candidates'] as $candidate) {
        $this->line($candidate);
    }
    $this->info(count($result['candidates']).($actor ? ' tables marked Occupied.' : ' tables would be marked Occupied.'));

    return 0;
})->purpose('Reconcile legacy table states from active orders');
