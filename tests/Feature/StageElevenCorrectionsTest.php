<?php

use App\Models\ActivityLog;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Services\WorkspaceRevisionService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoStaffSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

test('public reset acknowledges eligible, throttled, unknown and inactive email addresses alike', function () {
    $staff = User::factory()->create();
    $inactive = User::factory()->create(['status' => 'inactive']);
    Notification::fake();
    $form = route('password.request');

    $this->from($form)->post(route('password.email'), ['email' => $staff->email])
        ->assertRedirect($form)->assertSessionHasNoErrors();
    $acknowledgement = session('status');
    expect($acknowledgement)->toBe('If an eligible staff account matches that email, a password reset link will be sent.');
    foreach ([$staff->email, $inactive->email, 'unknown@example.test'] as $email) {
        $this->from($form)->post(route('password.email'), ['email' => $email])
            ->assertRedirect($form)->assertSessionHasNoErrors()->assertSessionHas('status', $acknowledgement)
            ->assertSessionMissing('_old_input.email');
    }

    Notification::assertSentToTimes($staff, ResetPassword::class, 1);
    Notification::assertNotSentTo($inactive, ResetPassword::class);
    $this->assertDatabaseCount('password_reset_tokens', 1);
});

test('the public reset route rate limits repeated submissions regardless of the account', function () {
    Notification::fake();
    $form = route('password.request');
    for ($index = 0; $index < 10; $index++) {
        $this->from($form)->post(route('password.email'), ['email' => "unknown-{$index}@example.test"])->assertRedirect($form);
    }

    $this->from($form)->post(route('password.email'), ['email' => 'another@example.test'])->assertTooManyRequests()->assertHeader('Retry-After');
    Notification::assertNothingSent();
});

test('only a successful single-use reset revokes existing database sessions of the target account', function () {
    config(['session.driver' => 'database']);
    $staff = User::factory()->create();
    $other = User::factory()->create();
    $guard = Auth::guard('web');
    $recallerName = $guard->getRecallerName();
    $recaller = implode('|', [$staff->id, $staff->getRememberToken(), $staff->getAuthPassword()]);
    $sessionCookie = config('session.cookie');
    $sessionIds = [Str::random(40), Str::random(40), Str::random(40)];
    foreach ([$staff, $staff, $other] as $index => $user) {
        DB::table('sessions')->insert([
            'id' => $sessionIds[$index], 'user_id' => $user->id, 'last_activity' => now()->timestamp,
            'payload' => base64_encode(json_encode([
                $guard->getName() => $user->id,
                'pos.identity' => hash('sha256', implode('|', [$user->id, $user->role, $user->getAuthPassword(), $user->getRememberToken() ?? ''])),
            ], JSON_THROW_ON_ERROR)),
        ]);
    }

    $reset = route('password.store');
    $password = Str::random(28);
    $payload = ['email' => $staff->email, 'password' => $password, 'password_confirmation' => $password];
    $expired = Password::createToken($staff);
    $this->travel(61)->minutes();
    $this->post($reset, $payload + ['token' => $expired])->assertSessionHasErrors('email');
    $this->post($reset, $payload + ['token' => 'invalid'])->assertSessionHasErrors('email');
    expect(DB::table('sessions')->where('user_id', $staff->id)->count())->toBe(2);

    $token = Password::createToken($staff);
    $this->post($reset, $payload + ['token' => $token])->assertRedirect(route('login'))->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('sessions', ['user_id' => $staff->id]);
    $this->assertDatabaseHas('sessions', ['id' => $sessionIds[2], 'user_id' => $other->id]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $staff->email]);
    expect($staff->refresh()->getRememberToken())->not->toBe(explode('|', $recaller)[1]);
    $this->post($reset, $payload + ['token' => $token])->assertSessionHasErrors('email');

    Auth::forgetGuards();
    $this->withCookie($sessionCookie, $sessionIds[0])->get(route('dashboard'))->assertRedirect(route('login'));
    Auth::forgetGuards();
    $this->withCookie($sessionCookie, $sessionIds[1])->withCookie($recallerName, $recaller)
        ->getJson(route('workspace.revisions'))->assertUnauthorized();
    Auth::forgetGuards();
    Cache::put('pos:'.hash('sha256', $sessionIds[2]).':activity', now()->timestamp, 600);
    $this->withCookie($sessionCookie, $sessionIds[2])->get(route('dashboard'))->assertOk();
    $this->assertAuthenticatedAs($other);

    Auth::forgetGuards();
    session()->flush();
    $this->withCookie($sessionCookie, Str::random(40))->withCookie($recallerName, '');
    $this->post(route('login'), ['email' => $staff->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->post(route('login'), ['email' => $staff->email, 'password' => $password])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($staff);
});

test('the maximum payable amount and quantity are persisted without rounding or duplicate effects', function () {
    $staff = User::factory()->create(['role' => 'cashier']);
    $item = MenuItemVariant::factory()->create(['price' => '0.01']);
    $payload = [
        'submission_key' => (string) Str::uuid(), 'customer_count' => 1, 'order_type' => 'takeout',
        'items' => [['menu_item_id' => $item->menu_item_id, 'variant_id' => $item->id, 'quantity' => '4294967295']],
    ];

    $this->actingAs($staff)->post(route('restaurant.orders.store'), $payload)->assertSessionHasNoErrors();
    $order = Order::sole();
    $this->post(route('restaurant.orders.store'), $payload)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('orders', 1);
    $this->post(route('restaurant.orders.pay', $order), ['payment_method' => 'cash', 'amount_received' => '99999999.99'])->assertSessionHasNoErrors();

    expect((int) $order->items()->sole()->quantity)->toBe(4294967295);
    expect($order->total_amount)->toBe('42949672.95');
    $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'amount_received' => '99999999.99', 'change_amount' => '57050327.04']);
});

test('invalid order quantities and calculated totals roll back every related effect', function (string $failure, string $field) {
    $staff = User::factory()->create(['role' => 'cashier']);
    $table = RestaurantTable::factory()->create();
    $item = MenuItemVariant::factory()->create(['price' => '99999999.99']);
    $line = ['menu_item_id' => $item->menu_item_id, 'variant_id' => $item->id, 'quantity' => $failure === 'quantity' ? '4294967296' : 1];
    $lines = match ($failure) {
        'line' => [array_replace($line, ['quantity' => 2])],
        'total' => [$line, $line],
        default => [$line],
    };
    $payload = ['customer_count' => 1, 'order_type' => 'dine_in', 'table_selection' => $table->orderSelection(), 'items' => $lines, 'notes' => 'Retain this cart'];
    $revisions = app(WorkspaceRevisionService::class)->versions(['orders', 'tables']);

    $this->actingAs($staff)->from(route('restaurant.orders', ['view' => 'create']))
        ->post(route('restaurant.orders.store'), $payload)
        ->assertSessionHasErrors($field)->assertSessionHasInput('notes', 'Retain this cart');

    foreach (['orders', 'order_items', 'payments', 'activity_logs', 'notifications'] as $tableName) {
        $this->assertDatabaseCount($tableName, 0);
    }
    expect($table->fresh()->status)->toBe('available');
    expect(app(WorkspaceRevisionService::class)->versions(['orders', 'tables']))->toBe($revisions);
})->with([
    'unsigned integer overflow' => ['quantity', 'items.0.quantity'],
    'line subtotal overflow' => ['line', 'order'],
    'order subtotal overflow' => ['total', 'order'],
]);

test('payment and checkout drafts reject tender outside database precision or range', function (string $amount) {
    $staff = User::factory()->create(['role' => 'cashier']);
    $item = MenuItemVariant::factory()->create(['price' => '25.00']);
    $orderPayload = ['customer_count' => 1, 'order_type' => 'takeout', 'items' => [['menu_item_id' => $item->menu_item_id, 'quantity' => 1, 'variant_id' => $item->id]]];
    $this->actingAs($staff)->post(route('restaurant.orders.store'), $orderPayload)->assertSessionHasNoErrors();
    $order = Order::sole();
    $before = app(WorkspaceRevisionService::class)->versions(['orders', 'tables']);

    $this->post(route('restaurant.orders.store'), $orderPayload + ['amount_received' => $amount])->assertSessionHasErrors('amount_received');
    $this->post(route('restaurant.orders.pay', $order), ['payment_method' => 'credit_card', 'card_network' => 'BDO', 'amount_received' => $amount, 'reference_number' => 'SYNTHETIC'])
        ->assertSessionHasErrors('amount_received')->assertSessionHasInput('amount_received', $amount);

    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('payments', 0);
    $this->assertDatabaseCount('notifications', 0);
    $this->assertDatabaseMissing('activity_logs', ['action' => 'payment.completed']);
    expect(app(WorkspaceRevisionService::class)->versions(['orders', 'tables']))->toBe($before);
})->with(['fractional cent' => '25.001', 'above decimal maximum' => '100000000.00', 'out of scale exponential' => '1e999']);

test('catalog prices and variants reject unsupported storage precision before saving', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $item = MenuItemVariant::factory()->create();

    $this->actingAs($admin)->patch(route('restaurant.menu.update', $item->menu_item_id), [
        'price' => '100000000.00', 'variants_present' => 1, 'variants' => [['label' => 'Test', 'price' => '10.001']],
    ])->assertSessionHasErrors(['price', 'variants.0.price']);
    expect($item->fresh()->label)->toBe($item->label);
});

test('staff role and account status changes produce one private audit event per actual change', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $manager = User::factory()->create(['role' => 'manager']);
    $staff = User::factory()->create(['role' => 'cashier']);
    $update = route('restaurant.users.update', $staff);
    $toggle = route('restaurant.users.toggle', $staff);
    $attributes = ['name' => $staff->name, 'email' => $staff->email, 'role' => User::KITCHEN_ROLE];

    $this->actingAs($manager)->patch($update, $attributes)->assertSessionHasErrors('role');
    $this->actingAs($admin)->patch($update, $attributes)->assertSessionHasNoErrors();
    $this->patch($update, $attributes)->assertSessionHasNoErrors();
    $this->patch($toggle, ['expected_status' => 'active'])->assertSessionHasNoErrors();
    $this->patch($toggle, ['expected_status' => 'active'])->assertConflict();
    $this->patch($toggle, ['expected_status' => 'inactive'])->assertSessionHasNoErrors();

    $events = ActivityLog::query()->where('target_user_id', $staff->id)->oldest('id')->get();
    expect($events->pluck('action')->all())->toBe(['staff.role_changed', 'staff.deactivated', 'staff.activated']);
    expect($events->pluck('actor_id')->unique()->values()->all())->toBe([$admin->id]);
    $this->get(route('restaurant.logs'))->assertOk()->assertSee(['Cashier → Kitchen Staff', 'Active → Inactive', 'Inactive → Active']);
    $this->actingAs($manager)->get(route('restaurant.logs'))->assertOk()->assertDontSee(['Staff role changed', 'Staff account activated', 'Staff account deactivated']);
});

test('a failed administrative audit write rolls back the staff mutation', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $staff = User::factory()->create(['role' => 'cashier']);
    Exceptions::fake([RuntimeException::class]);
    Event::listen('eloquent.created: '.ActivityLog::class, function (ActivityLog $event): void {
        if ($event->action === 'staff.role_changed') {
            throw new RuntimeException('Synthetic audit failure.');
        }
    });

    $this->actingAs($admin)->patch(route('restaurant.users.update', $staff), [
        'name' => $staff->name, 'email' => $staff->email, 'role' => User::KITCHEN_ROLE,
    ])->assertServerError();

    expect($staff->fresh()->role)->toBe('cashier');
    $this->assertDatabaseMissing('activity_logs', ['target_user_id' => $staff->id]);
    Exceptions::assertReported(RuntimeException::class);
});

test('normal seeding creates sample catalog only and the explicit demo seeder preserves existing accounts', function () {
    $this->seed(DatabaseSeeder::class);
    $this->assertDatabaseCount('users', 0);
    expect(DB::table('menu_items')->exists())->toBeTrue();
    $this->seed(DemoStaffSeeder::class);
    $admin = User::query()->where('role', 'admin')->sole();
    $admin->update(['name' => 'Existing Demo Owner']);

    $this->seed(DemoStaffSeeder::class);

    $this->assertDatabaseCount('users', 2);
    expect($admin->fresh()->name)->toBe('Existing Demo Owner');
});

test('demo credentials cannot be seeded in a non-demo environment', function () {
    app()->instance('env', 'production');

    expect(fn () => app(DemoStaffSeeder::class)->run())->toThrow(RuntimeException::class, 'Demo staff seeding requires a local or testing environment.');
    $this->assertDatabaseCount('users', 0);
});

test('the initial admin can be bootstrapped once from a private interactive prompt', function () {
    $password = Str::random(24);

    $this->artisan('staff:bootstrap-admin')
        ->expectsQuestion('Admin name', 'Initial Admin')
        ->expectsQuestion('Admin email address', 'bootstrap@example.test')
        ->expectsQuestion('New password', $password)
        ->expectsQuestion('Confirm password', $password)
        ->assertSuccessful();

    $admin = User::sole();
    expect($admin->role)->toBe('admin');
    expect($admin->isActiveStaff())->toBeTrue();
    expect(Hash::check($password, $admin->getAuthPassword()))->toBeTrue();
    $this->artisan('staff:bootstrap-admin')->assertFailed();
    $this->assertDatabaseCount('users', 1);
});
