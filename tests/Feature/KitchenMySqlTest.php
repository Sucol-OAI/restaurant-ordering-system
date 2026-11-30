<?php

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Services\OrderNotificationService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\TableStatusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

function isolatedKitchenMysql(): string
{
    $schema = (string) getenv('STAGE102_MYSQL_TEST_DATABASE');
    if (! preg_match('/\Arestaurant_stage102_[a-z0-9_]+\z/', $schema)) {
        throw new RuntimeException('Set STAGE102_MYSQL_TEST_DATABASE to a migrated, isolated restaurant_stage102_ schema.');
    }

    config(['database.connections.mysql.url' => null, 'database.connections.mysql.host' => '127.0.0.1',
        'database.connections.mysql.port' => (int) (getenv('STAGE102_MYSQL_TEST_PORT') ?: 3306), 'database.connections.mysql.database' => $schema,
        'database.connections.mysql.username' => 'root', 'database.connections.mysql.password' => '']);
    DB::purge('mysql');
    DB::setDefaultConnection('mysql');

    return $schema;
}

function mysqlKitchenVariant(): MenuItemVariant
{
    $category = Category::create(['category_name' => 'Stage 10.2 '.Str::uuid()]);
    $item = MenuItem::create(['category_id' => $category->id, 'name' => 'MySQL test meal', 'price' => 35, 'is_available' => true]);

    return MenuItemVariant::factory()->create(['menu_item_id' => $item->id, 'price' => 55]);
}

function competingKitchenAction(string $schema, string $scenario, array $arguments): Process
{
    $code = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        config(['database.connections.mysql.url' => null, 'database.connections.mysql.password' => '']);
        $database = Illuminate\Support\Facades\DB::connection();
        if ($database->getDriverName() !== 'mysql' || !str_starts_with($database->getDatabaseName(), 'restaurant_stage102_')) {
            exit(2);
        }
        $database->statement('SET SESSION innodb_lock_wait_timeout = 15');
        $arguments = json_decode(base64_decode($argv[2]), true, flags: JSON_THROW_ON_ERROR);
        $order = App\Models\Order::findOrFail($arguments['order']);
        $actor = App\Models\User::findOrFail($arguments['actor']);
        echo 'READY '.$database->selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
        fflush(STDOUT);
        try {
            $result = match ($argv[1]) {
                'transition', 'pay-before-prepare' => app(App\Services\OrderService::class)->updateStatus($order, 'preparing', $actor, 'pending')->status,
                'ready' => app(App\Services\OrderService::class)->updateStatus($order, 'ready', $actor, 'preparing')->status,
                'complete' => app(App\Services\OrderService::class)->updateStatus($order, 'completed', $actor, 'ready')->status,
                'payment', 'prepare-before-pay' => app(App\Services\PaymentService::class)->pay($order, $arguments['payment'], $actor)->id,
                'cancel-first' => app(App\Services\PaymentService::class)->pay($order, $arguments['payment'], $actor)->id,
                'cancel' => app(App\Services\OrderService::class)->updateStatus($order, 'cancelled', $actor, 'pending', 'unpaid')->status,
                'claim' => app(App\Services\OrderNotificationService::class)->claim($actor, $arguments['notification']),
                'submit', 'same-table', 'release-before-order' => app(App\Services\OrderService::class)->create($arguments['payload'], $actor)->id,
                'order-before-release' => app(App\Services\TableStatusService::class)->change(
                    App\Models\RestaurantTable::findOrFail($arguments['table']), $actor, 'occupied', 0, 'available'
                ),
            };
            echo json_encode(['result' => $result], JSON_THROW_ON_ERROR).PHP_EOL;
        } catch (Illuminate\Validation\ValidationException $exception) {
            echo json_encode(['rejected' => collect($exception->errors())->flatten()->first()], JSON_THROW_ON_ERROR).PHP_EOL;
        } catch (InvalidArgumentException $exception) {
            echo json_encode(['rejected' => $exception->getMessage()], JSON_THROW_ON_ERROR).PHP_EOL;
        }
        PHP;

    return new Process([PHP_BINARY, '-r', $code, $scenario, base64_encode(json_encode($arguments, JSON_THROW_ON_ERROR))],
        base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $schema, 'DB_URL' => '',
            'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) (getenv('STAGE102_MYSQL_TEST_PORT') ?: 3306), 'DB_USERNAME' => 'root', 'DB_PASSWORD' => false,
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
        ], timeout: 45);
}

test('concurrent kitchen workflow writes serialize on separate MySQL connections', function (string $scenario) {
    $schema = isolatedKitchenMysql();
    $database = DB::connection('mysql');
    $process = null;

    try {
        $cashier = User::factory()->create();
        $secondCashier = User::factory()->create();
        $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
        $secondKitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
        $variant = mysqlKitchenVariant();
        $payload = ['order_type' => 'takeout', 'submission_key' => (string) Str::uuid(),
            'items' => [['menu_item_id' => $variant->menu_item_id, 'variant_id' => $variant->id, 'quantity' => 1]]];
        $orders = app(OrderService::class);
        $payments = app(PaymentService::class);
        $inbox = app(OrderNotificationService::class);
        $order = $orders->create($payload, $cashier);
        $payment = ['payment_method' => 'cash', 'amount_received' => 60];
        $recipient = null;
        if (in_array($scenario, ['transition', 'claim', 'ready', 'complete'], true)) {
            $payments->pay($order, $payment, $cashier);
            $recipient = $kitchen->notifications()->sole();
        }
        if (in_array($scenario, ['ready', 'complete'], true)) {
            $orders->updateStatus($order, 'preparing', $kitchen, 'pending');
        }
        if ($scenario === 'complete') {
            $orders->updateStatus($order, 'ready', $kitchen, 'preparing');
        }
        $actor = match ($scenario) {
            'transition', 'ready', 'pay-before-prepare' => $secondKitchen,
            'claim' => $kitchen,
            'cancel' => User::factory()->create(['role' => 'manager']),
            'submit', 'complete', 'payment', 'prepare-before-pay', 'cancel-first' => $cashier,
            default => $secondCashier,
        };
        $payload['submission_key'] = (string) Str::uuid();
        $parentId = (int) $database->selectOne('SELECT CONNECTION_ID() AS id')->id;
        $database->beginTransaction();
        if ($scenario === 'submit') {
            User::query()->lockForUpdate()->findOrFail($cashier->id);
        } else {
            Order::lockForWorkflow($order->id);
        }

        $process = competingKitchenAction($schema, $scenario, [
            'order' => $order->id, 'actor' => $actor->id, 'payment' => $payment,
            'notification' => $recipient?->id, 'payload' => $payload,
        ]);
        $process->start();
        $childId = awaitMysqlLockWait($database, $parentId);

        $winner = match ($scenario) {
            'transition' => $orders->updateStatus($order, 'preparing', $kitchen, 'pending')->status,
            'ready' => $orders->updateStatus($order, 'ready', $kitchen, 'preparing')->status,
            'complete' => $orders->updateStatus($order, 'completed', $cashier, 'ready')->status,
            'prepare-before-pay' => expect(fn (): Order => $orders->updateStatus($order, 'preparing', $kitchen, 'pending'))
                ->toThrow(InvalidArgumentException::class, 'The order must be paid before preparation starts.'),
            'payment', 'cancel', 'pay-before-prepare' => $payments->pay($order, $payment, $cashier)->id,
            'cancel-first' => $orders->updateStatus($order, 'cancelled', User::factory()->create(['role' => 'manager']), 'pending', 'unpaid')->status,
            'claim' => $inbox->claim($kitchen, $recipient->id),
            'submit' => $orders->create($payload, $cashier)->id,
        };
        $database->commit();

        $process->wait();
        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
        $output = preg_split('/\R/', trim($process->getOutput()));
        expect($output[0])->toBe('READY '.$childId)->and($childId)->not->toBe($parentId);
        $result = json_decode(end($output), true, flags: JSON_THROW_ON_ERROR);
        match ($scenario) {
            'transition', 'ready', 'complete' => expect($result['rejected'])->toContain('The order changed'),
            'pay-before-prepare' => expect($result)->toBe(['result' => 'preparing']),
            'prepare-before-pay' => expect($result)->toBe(['result' => $order->payment()->sole()->id]),
            'payment' => expect($result['rejected'])->toContain('already has a payment'),
            'cancel' => expect($result['rejected'])->toContain('The order changed'),
            'cancel-first' => expect($result['rejected'])->toContain('Cancelled orders cannot be paid'),
            'claim' => expect($winner)->toBe('eligible')->and($result)->toBe(['result' => null]),
            'submit' => expect($result)->toBe(['result' => $winner]),
        };
        expect($order->refresh()->status)->toBe(match ($scenario) {
            'transition', 'pay-before-prepare' => 'preparing',
            'ready' => 'ready',
            'complete' => 'completed',
            'cancel-first' => 'cancelled',
            default => 'pending',
        });
        expect($order->payment()->count())->toBe(in_array($scenario, ['submit', 'cancel-first'], true) ? 0 : 1);
        expect(DB::table('activity_logs')->where('order_id', $order->id)->where('action', 'order.status_changed')->count())
            ->toBe(match ($scenario) {
                'transition', 'cancel-first', 'pay-before-prepare' => 1,
                'ready' => 2,
                'complete' => 3,
                default => 0,
            });
        if (in_array($scenario, ['ready', 'complete'], true)) {
            expect($cashier->notifications()->where('event_key', 'order:'.$order->id.':ready')->count())->toBe(1);
        }
        if ($scenario === 'submit') {
            expect($cashier->orders()->where('submission_key', $payload['submission_key'])->count())->toBe(1);
        }
    } finally {
        if ($database->transactionLevel() > 0) {
            $database->rollBack(0);
        }
        if ($process?->isRunning()) {
            $process->stop(0);
        }
        DB::setDefaultConnection('sqlite');
    }
})->with(['transition', 'ready', 'complete', 'payment', 'cancel', 'cancel-first', 'pay-before-prepare', 'prepare-before-pay', 'claim', 'submit'])
    ->skip(fn () => ! getenv('STAGE102_MYSQL_TEST_DATABASE'), 'Requires an explicitly named isolated Laragon MySQL schema.')
    ->group('stage102-mysql');

test('concurrent table release and orders preserve the active order invariant on MySQL', function (string $scenario) {
    $schema = isolatedKitchenMysql();
    $database = DB::connection('mysql');
    $process = null;

    try {
        $cashier = User::factory()->create();
        $secondCashier = User::factory()->create();
        $table = RestaurantTable::factory()->create([
            'label' => 'Stage 10.5 '.Str::uuid(),
            'status' => $scenario === 'same-table' ? 'available' : 'occupied',
        ]);
        $variant = mysqlKitchenVariant();
        $orders = app(OrderService::class);
        $items = [['menu_item_id' => $variant->menu_item_id, 'variant_id' => $variant->id, 'quantity' => 1]];
        $order = $orders->create(['order_type' => 'takeout', 'items' => $items], $cashier);
        $payload = ['order_type' => 'dine_in', 'items' => $items, 'submission_key' => (string) Str::uuid(),
            'table_selection' => $table->orderSelection()];
        $parentId = (int) $database->selectOne('SELECT CONNECTION_ID() AS id')->id;
        $database->beginTransaction();
        RestaurantTable::query()->lockForUpdate()->findOrFail($table->id);
        $process = competingKitchenAction($schema, $scenario, [
            'order' => $order->id, 'actor' => $secondCashier->id, 'table' => $table->id, 'payload' => $payload,
        ]);
        $process->start();
        $childId = awaitMysqlLockWait($database, $parentId);

        if ($scenario === 'release-before-order') {
            app(TableStatusService::class)->change($table, $cashier, 'occupied', 0, 'available');
        } else {
            $orders->create([...$payload, 'submission_key' => (string) Str::uuid()], $cashier);
        }
        $database->commit();

        expect($process->wait())->toBe(0, $process->getErrorOutput());
        $output = preg_split('/\R/', trim($process->getOutput()));
        expect($output[0])->toBe('READY '.$childId)->and($childId)->not->toBe($parentId);
        $response = json_decode(end($output), true, flags: JSON_THROW_ON_ERROR);
        expect($response['rejected'])->toContain($scenario === 'order-before-release' ? 'has an active order' : 'status changed');
        expect($table->fresh()->status)->toBe($scenario === 'release-before-order' ? 'available' : 'occupied');
        expect($table->activeOrders()->count())->toBe($scenario === 'release-before-order' ? 0 : 1);
        expect($secondCashier->orders()->where('submission_key', $payload['submission_key'])->exists())->toBeFalse();
    } finally {
        if ($database->transactionLevel() > 0) {
            $database->rollBack(0);
        }
        if ($process?->isRunning()) {
            $process->stop(0);
        }
        DB::setDefaultConnection('sqlite');
    }
})->with(['same-table', 'release-before-order', 'order-before-release'])
    ->skip(fn () => ! getenv('STAGE102_MYSQL_TEST_DATABASE'), 'Requires an explicitly named isolated Laragon MySQL schema.')
    ->group('stage102-mysql');

test('mysql synchronization avoids loading unchanged collections on a mixed workload', function () {
    isolatedKitchenMysql();
    $database = DB::connection('mysql');

    try {
        $cashier = User::factory()->create();
        $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
        $variant = mysqlKitchenVariant();
        $timestamp = now()->startOfSecond();
        $orderPrefix = 'BENCH-'.Str::random(8).'-';
        $tables = [];
        for ($index = 0; $index < 48; $index++) {
            $tables[] = DB::table('restaurant_tables')->insertGetId(['label' => $orderPrefix.$index, 'status' => 'available']);
        }
        $base = [
            'user_id' => $cashier->id, 'order_type' => 'takeout', 'subtotal' => 35, 'total_amount' => 35,
            'status' => 'completed', 'ordered_at' => $timestamp->copy()->subDays(30), 'restaurant_table_id' => null,
        ];
        for ($batch = 0; $batch < 10; $batch++) {
            DB::table('orders')->insert(array_map(fn (int $index): array => [
                ...$base, 'order_number' => $orderPrefix.$index,
            ], range($batch * 400, $batch * 400 + 399)));
        }
        for ($index = 0; $index < 72; $index++) {
            $order = DB::table('orders')->insertGetId([
                ...$base, 'order_number' => $orderPrefix.'active-'.$index, 'status' => Order::ACTIVE_STATUSES[$index % 3],
                'ordered_at' => $timestamp->copy()->subMinutes($index), 'restaurant_table_id' => $tables[$index % 48],
            ]);
            DB::table('order_items')->insert([
                'order_id' => $order, 'menu_item_id' => $variant->menu_item_id, 'menu_item_name' => 'Bench rice',
                'quantity' => 2, 'unit_price' => 35, 'subtotal' => 70, 'instructions' => 'No garnish',
            ]);
        }

        $notifications = array_map(fn (int $index): array => [
            'id' => (string) Str::uuid(), 'type' => 'benchmark', 'notifiable_type' => $kitchen->getMorphClass(),
            'notifiable_id' => $index < 40 ? $kitchen->id : $cashier->id,
            'data' => json_encode(['order_id' => $order, 'order_number' => $orderPrefix.'active-71'], JSON_THROW_ON_ERROR),
            'audience_role' => $index < 40 ? $kitchen->role : $cashier->role,
            'created_at' => $timestamp->copy()->subSeconds($index), 'read_at' => $index % 2 === 0 ? $timestamp : null,
        ], range(0, 999));
        foreach (array_chunk($notifications, 250) as $batch) {
            DB::table('notifications')->insert($batch);
        }
        $database->select('ANALYZE TABLE orders, order_items, notifications, restaurant_tables');

        $endpoints = [
            'kitchen' => ['kitchen.orders.index', $kitchen, 'orders', 3, 1],
            'tables' => ['workspace.tables', $cashier, 'tables', 2, 1],
            'inbox' => ['restaurant.notifications.sync', $kitchen, 'recent', 5, 3],
        ];
        $report = [];
        foreach ($endpoints as $name => [$route, $actor, $collection, $changedLimit, $unchangedLimit]) {
            $this->actingAs($actor)->getJson(route($route))->assertOk();
            $database->enableQueryLog();
            $database->flushQueryLog();
            $initial = $this->getJson(route($route))->assertOk()->assertJsonPath('changed', true);
            $queries = $database->getQueryLog();
            expect(count($queries))->toBeLessThanOrEqual($changedLimit);
            $plans = [];
            foreach ($queries as $query) {
                foreach ($database->select('EXPLAIN '.$query['query'], $query['bindings']) as $plan) {
                    $plans[] = [$plan->table, $plan->key, $plan->rows, $plan->Extra];
                }
            }
            $snapshotTimes = [];
            $unchangedTimes = [];
            $unchanged = route($route, ['revision' => $initial->json('revision')]);
            for ($index = 0; $index < 12; $index++) {
                $start = hrtime(true);
                $this->getJson(route($route))->assertOk()->assertJsonPath('changed', true);
                $snapshotTimes[] = (hrtime(true) - $start) / 1e6;
                $database->flushQueryLog();
                $start = hrtime(true);
                $same = $this->getJson($unchanged)->assertOk()->assertJsonPath('changed', false)->assertJsonMissingPath($collection);
                $unchangedTimes[] = (hrtime(true) - $start) / 1e6;
                expect(count($database->getQueryLog()))->toBeLessThanOrEqual($unchangedLimit);
            }
            sort($snapshotTimes);
            sort($unchangedTimes);
            $report[$name] = [
                'queries' => [count($queries), count($database->getQueryLog())],
                'bytes' => [strlen($initial->getContent()), strlen($same->getContent())],
                'median_ms' => [
                    round(($snapshotTimes[5] + $snapshotTimes[6]) / 2, 2),
                    round(($unchangedTimes[5] + $unchangedTimes[6]) / 2, 2),
                ],
                'plans' => $plans,
            ];
            $database->disableQueryLog();
        }
        fwrite(STDOUT, 'MYSQL_SYNC_WORKLOAD '.json_encode($report, JSON_THROW_ON_ERROR).PHP_EOL);
    } finally {
        DB::setDefaultConnection('sqlite');
    }
})->skip(fn () => ! getenv('STAGE102_MYSQL_WORKLOAD'), 'Requires a dedicated disposable Laragon MySQL schema.')
    ->group('stage102-mysql-workload');
