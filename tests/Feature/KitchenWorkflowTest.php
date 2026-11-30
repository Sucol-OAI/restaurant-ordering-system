<?php

use App\Models\ActivityLog;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Services\OrderNotificationService;
use App\Services\OrderService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

function kitchenOrderPayload(array $overrides = []): array
{
    $item = MenuItemVariant::factory()->create(['price' => 55]);

    return [...[
        'submission_key' => (string) Str::uuid(),
        'customer_count' => 1, 'order_type' => 'takeout',
        'customer_name' => 'Private customer',
        'notes' => 'Pack utensils',
        'items' => [[
            'menu_item_id' => $item->menu_item_id, 'variant_id' => $item->id,
            'quantity' => 1, 'instructions' => 'No ice',
        ]],
    ], ...$overrides];
}

test('kitchen sign in ignores intended office URLs and only grants the kitchen and self-service routes', function () {
    $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $owner = User::factory()->create();
    $order = app(OrderService::class)->create(kitchenOrderPayload(), $owner);

    $this->withSession(['url.intended' => route('restaurant.reports')])
        ->post(route('login'), ['email' => $kitchen->email, 'password' => 'password'])->assertRedirect(route('kitchen.dashboard'));
    $this->withCredentials()->withCookie(session()->getName(), session()->getId());
    $this->get(route('dashboard'))->assertRedirect(route('kitchen.dashboard'));
    $this->get(route('kitchen.dashboard'))->assertOk()->assertSee('Kitchen Staff')->assertSee('Open KDS')->assertDontSee('Create Order');
    $this->get(route('kitchen.kds'))->assertOk();
    $this->get(route('profile.edit'))->assertOk()->assertSee('Kitchen Staff')->assertSee('Request to Delete Account')->assertDontSee('delete-account-form');
    $this->patch(route('profile.update'), ['name' => 'Kitchen lead', 'email' => $kitchen->email, 'role' => 'admin', 'status' => 'inactive'])
        ->assertSessionHasNoErrors();
    expect($kitchen->refresh()->only(['name', 'role', 'status']))->toBe([
        'name' => 'Kitchen lead', 'role' => User::KITCHEN_ROLE, 'status' => 'active',
    ]);
    $this->put(route('password.update'), [
        'current_password' => 'password', 'password' => 'chef-password', 'password_confirmation' => 'chef-password',
    ])->assertSessionHasNoErrors();
    $this->withCookie(session()->getName(), session()->getId());
    $this->get(route('restaurant.notifications'))->assertOk();
    $this->getJson(route('workspace.revisions'))->assertOk()->assertJsonMissingPath('tables');

    foreach (['restaurant.orders', 'restaurant.reports', 'restaurant.reports.print', 'restaurant.logs', 'restaurant.users',
        'restaurant.menu', 'restaurant.categories', 'restaurant.tables', 'workspace.tables'] as $route) {
        $this->get(route($route))->assertForbidden();
    }
    $this->postJson(route('restaurant.orders.store'), [])->assertForbidden();
    $this->postJson(route('restaurant.orders.pay', $order), [])->assertForbidden();
    $this->patchJson(route('restaurant.orders.update', $order), ['status' => 'cancelled'])->assertForbidden();
    $this->patchJson(route('kitchen.orders.prepare', $order->order_number), ['status' => 'completed'])->assertUnprocessable();
    $this->deleteJson('/profile', ['password' => 'chef-password'])->assertStatus(405);

    $kitchen->update(['status' => 'inactive']);
    $this->actingAs($kitchen)->getJson(route('kitchen.orders.index'))->assertForbidden();
    $this->post(route('login'), ['email' => $kitchen->email, 'password' => 'chef-password'])->assertSessionHasErrors('email');
    $owner->role = 'unknown';
    $this->actingAs($owner)->get(route('dashboard'))->assertForbidden();
});

test('only Admin can manage Kitchen Staff and Manager keeps the cashier boundary', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $manager = User::factory()->create(['role' => 'manager']);
    $account = ['name' => 'New Kitchen Staff', 'email' => 'kitchen-test@example.test', 'password' => 'password', 'role' => User::KITCHEN_ROLE];

    $roleOptions = function (string $html, string $form): array {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return array_map(fn (DOMElement $option): array => [
            $option->getAttribute('value'), trim($option->textContent), $option->hasAttribute('selected'),
        ], iterator_to_array((new DOMXPath($document))->query('//*[@id="'.$form.'"]//select[@name="role"]/option')));
    };

    $managerDirectory = $this->actingAs($manager)->get(route('restaurant.users'))->assertOk();
    $managerOptions = $roleOptions($managerDirectory->getContent(), 'record-create-form');
    expect(array_column($managerOptions, 0))->toBe(['cashier']);
    $this->actingAs($manager)->post(route('restaurant.users.store'), $account)->assertSessionHasErrors('role');
    $adminDirectory = $this->actingAs($admin)->get(route('restaurant.users'))->assertOk();
    $adminOptions = $roleOptions($adminDirectory->getContent(), 'record-create-form');
    expect($adminOptions)->toContain([User::KITCHEN_ROLE, 'Kitchen Staff', false], ['cashier', 'Cashier', true]);

    $this->actingAs($admin)->post(route('restaurant.users.store'), $account)->assertSessionHasNoErrors();
    $kitchen = User::where('email', $account['email'])->sole();
    $filteredDirectory = $this->get(route('restaurant.users', ['role' => User::KITCHEN_ROLE, 'search' => $account['email']]))
        ->assertOk()->assertSee($account['name'])->assertDontSee($manager->email);
    expect($roleOptions($filteredDirectory->getContent(), 'staff-edit-'.$kitchen->id.'-form'))
        ->toContain([User::KITCHEN_ROLE, 'Kitchen Staff', true]);

    $this->actingAs($manager)->get(route('restaurant.users'))->assertOk()->assertDontSee($account['email']);
    $this->patch(route('restaurant.users.update', $kitchen), ['name' => 'unauthorized'])->assertForbidden();
    $this->patch(route('restaurant.users.toggle', $kitchen))->assertForbidden();
    $this->post(route('restaurant.users.reset-password', $kitchen))->assertForbidden();
    $this->delete(route('restaurant.users.delete', $kitchen))->assertForbidden();

    $this->actingAs($admin)->patch(route('restaurant.users.update', $kitchen), [
        'name' => 'Kitchen lead', 'email' => $kitchen->email, 'role' => User::KITCHEN_ROLE,
    ])->assertSessionHasNoErrors();
    $this->patch(route('restaurant.users.toggle', $kitchen), ['expected_status' => 'active'])->assertSessionHasNoErrors();
    expect($kitchen->refresh()->status)->toBe('inactive');
    $oldToken = $kitchen->remember_token;
    $this->patch(route('restaurant.users.toggle', $kitchen), ['expected_status' => 'inactive'])->assertSessionHasNoErrors();
    expect($kitchen->refresh()->status)->toBe('active')->and($kitchen->remember_token)->not->toBe($oldToken);
    $this->post(route('restaurant.users.reset-password', $kitchen))->assertSessionHasNoErrors();
    Notification::assertSentTo($kitchen, ResetPassword::class);
    $this->delete(route('restaurant.users.delete', $kitchen))->assertSessionHasNoErrors();
    $this->assertModelMissing($kitchen);
});

test('the cross-date kitchen queue carries a strict ticket and item allowlist and a committed revision', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'name' => 'Private cashier']);
    $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $admin = User::factory()->create(['role' => 'admin']);
    $payload = kitchenOrderPayload();
    $service = app(OrderService::class);
    $this->travel(-2)->days();
    $first = $service->create($payload, $cashier);
    $savedName = $first->items()->sole()->menu_item_name;
    $first->items()->sole()->menuItem->update(['name' => 'Renamed menu item']);
    $this->travelBack();
    $second = $service->create([...$payload, 'submission_key' => (string) Str::uuid()], $cashier);
    $third = $service->create([...$payload, 'submission_key' => (string) Str::uuid()], $cashier);

    $this->actingAs($cashier)->getJson(route('kitchen.orders.index'))->assertForbidden();
    $this->get(route('kitchen.kds'))->assertForbidden();
    $this->patchJson(route('restaurant.orders.update', $first), ['status' => 'preparing', 'expected_status' => 'pending'])->assertForbidden();
    $this->patchJson(route('kitchen.orders.prepare', $first->order_number), ['status' => 'preparing', 'expected_status' => 'pending'])->assertForbidden();
    $this->get(route('restaurant.orders', ['order' => $first->id]))->assertOk()->assertDontSee('Start Preparing');

    $snapshot = $this->actingAs($kitchen)->getJson(route('kitchen.orders.index'))->assertOk()
        ->assertJsonPath('orders.0.order_number', $first->order_number)
        ->assertJsonPath('orders.1.order_number', $second->order_number)
        ->assertJsonPath('orders.2.order_number', $third->order_number)
        ->assertJsonPath('orders.0.can_start', false)->assertJsonPath('orders.0.items.0.name', $savedName)
        ->assertDontSee('Private customer')->assertDontSee('Private cashier');
    expect(array_keys($snapshot->json('orders.0')))->toBe([
        'order_number', 'order_type', 'table_label', 'ordered_at', 'status', 'notes', 'can_start', 'items',
    ])->and(array_keys($snapshot->json('orders.0.items.0')))->toBe(['name', 'quantity', 'variant', 'instructions']);

    $revision = $snapshot->json('revision');
    $this->getJson(route('kitchen.orders.index', ['revision' => $revision]))->assertJsonPath('changed', false)->assertJsonMissingPath('orders');
    $legacyLine = $third->items()->sole();
    $legacyLine->update(['menu_item_name' => null]);
    $this->actingAs($admin)->patch(route('restaurant.menu.update', $legacyLine->menu_item_id), ['name' => 'Legacy fallback name'])
        ->assertSessionHasNoErrors();
    $revision = $this->actingAs($kitchen)->getJson(route('kitchen.orders.index', ['revision' => $revision]))
        ->assertJsonPath('changed', true)->assertJsonPath('orders.0.items.0.name', $savedName)
        ->assertJsonPath('orders.2.items.0.name', 'Legacy fallback name')->json('revision');
    $this->actingAs($cashier)->get(route('restaurant.orders', ['search' => $savedName, 'order' => $first->id]))
        ->assertOk()->assertSeeText($first->order_number)->assertSeeText($savedName)->assertDontSeeText('Legacy fallback name');
    $this->get(route('restaurant.orders', ['search' => 'Legacy fallback name', 'order' => $third->id]))
        ->assertOk()->assertSeeText($third->order_number)->assertSeeText('Legacy fallback name')->assertDontSeeText($first->order_number);

    $this->actingAs($kitchen);
    $prepare = route('kitchen.orders.prepare', $first->order_number);
    $this->get(route('kitchen.orders.show', $first->order_number))
        ->assertRedirect(route('kitchen.kds', ['order' => $first->order_number]));
    $this->patchJson($prepare, ['status' => 'preparing', 'expected_status' => 'pending'])->assertConflict();
    $this->actingAs($cashier)->post(route('restaurant.orders.pay', $first), ['payment_method' => 'cash', 'amount_received' => 60])
        ->assertSessionHasNoErrors();
    $this->actingAs($admin)->getJson(route('kitchen.orders.index', ['revision' => $revision]))
        ->assertJsonPath('changed', true)->assertJsonPath('orders.0.can_start', true);
    $this->patchJson($prepare, ['status' => 'preparing', 'expected_status' => 'pending'])->assertOk();
    $this->actingAs($kitchen)->patchJson($prepare, ['status' => 'preparing', 'expected_status' => 'pending'])->assertConflict();
    $this->patchJson($prepare, ['status' => 'ready', 'expected_status' => 'preparing'])->assertOk();
    $this->actingAs($cashier)->patch(route('restaurant.orders.update', $first), ['status' => 'completed', 'expected_status' => 'ready'])
        ->assertSessionHasNoErrors();
    $this->actingAs($kitchen)->getJson(route('kitchen.orders.show', $first->order_number))->assertNotFound();

    $event = ActivityLog::where('order_id', $first->id)->where('resulting_status', 'ready')->sole();
    $kitchenName = $kitchen->name;
    $kitchen->update(['name' => 'Renamed staff']);
    expect($event->only(['actor_id', 'actor_name', 'actor_role', 'previous_status', 'resulting_status']))->toBe([
        'actor_id' => $kitchen->id, 'actor_name' => $kitchenName,
        'actor_role' => User::KITCHEN_ROLE, 'previous_status' => 'preparing', 'resulting_status' => 'ready',
    ])->and($event->actor_name)->not->toBe($kitchen->name);
});

test('submission retries return the same occupied dine-in order and reject changed payloads', function () {
    $cashier = User::factory()->create();
    $otherCashier = User::factory()->create();
    $table = RestaurantTable::factory()->create();
    $payload = kitchenOrderPayload(['customer_count' => 1, 'order_type' => 'dine_in', 'table_selection' => $table->orderSelection()]);
    $this->actingAs($cashier);
    $tableRevision = $this->getJson(route('workspace.tables'))->json('revision');
    $this->post(route('restaurant.orders.store'), $payload)->assertSessionHasNoErrors();
    $order = Order::sole();
    $details = route('restaurant.orders', ['order' => $order->id]);
    $this->post(route('restaurant.orders.store'), $payload)->assertRedirect($details);
    $this->getJson(route('restaurant.orders.submission', ['key' => $payload['submission_key']]))->assertJsonPath('destination', $details);
    $this->postJson(route('restaurant.orders.store'), [...$payload, 'notes' => 'Change order'])->assertConflict();
    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('order_items', 1);
    $this->assertDatabaseCount('activity_logs', 2);
    $this->getJson(route('workspace.tables', ['revision' => $tableRevision]))->assertJsonPath('changed', true)
        ->assertJsonPath('tables.0.status', 'occupied')->assertJsonPath('tables.0.has_active_order', true);
    $this->actingAs($otherCashier)->getJson(route('restaurant.orders.submission', ['key' => $payload['submission_key']]))->assertNotFound();
    $this->post(route('restaurant.orders.store'), [...$payload, 'customer_count' => 1, 'order_type' => 'takeout'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('orders', 2);
});

test('stale cancellation fails after payment and a failed notification rolls payment and its revision back', function () {
    $cashier = User::factory()->create();
    $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $order = app(OrderService::class)->create(kitchenOrderPayload(), $cashier);
    $pay = route('restaurant.orders.pay', $order);
    $payment = ['payment_method' => 'cash', 'amount_received' => 60];
    $this->actingAs($cashier);
    $originalRevision = $this->getJson(route('workspace.revisions'))->json('orders');
    $originalService = app(OrderNotificationService::class);
    $this->mock(OrderNotificationService::class, function ($mock): void {
        $mock->shouldReceive('paymentSaved')->once()->andThrow(new RuntimeException('Injected persistence failure'));
    });
    $this->postJson($pay, $payment)->assertServerError();
    $this->app->instance(OrderNotificationService::class, $originalService);
    $this->assertDatabaseCount('payments', 0);
    $this->assertDatabaseCount('notifications', 0);
    $this->assertDatabaseCount('activity_logs', 1);
    $this->getJson(route('workspace.revisions'))->assertJsonPath('orders', $originalRevision);

    $this->post($pay, $payment)->assertSessionHasNoErrors();
    $cancel = route('restaurant.orders.update', $order);
    $this->actingAs(User::factory()->create(['role' => 'admin']))->patch($cancel, ['status' => 'cancelled', 'void_reason' => 'Order cancelled', 'current_password' => 'password', 'expected_status' => 'pending', 'expected_payment_status' => 'unpaid'])
        ->assertSessionHasErrors('status');
    expect($order->refresh()->status)->toBe('pending');
    $this->patch($cancel, ['status' => 'cancelled', 'void_reason' => 'Order cancelled', 'current_password' => 'password', 'expected_status' => 'pending', 'expected_payment_status' => 'paid'])
        ->assertSessionHasNoErrors();
    expect($order->payment()->sole()->status)->toBe('paid')
        ->and($kitchen->notifications()->count())->toBe(2);
    $cancelled = $kitchen->notifications()->where('event_key', 'order:'.$order->id.':cancelledPaid')->sole();
    $this->actingAs($kitchen)->getJson(route('restaurant.notifications.sync'))->assertJsonCount(1, 'alerts')
        ->assertJsonPath('alerts.0.kind', 'cancelledPaid')->assertJsonPath('alerts.0.alert_kind', null);
    $this->postJson(route('restaurant.notifications.claim', $cancelled->id))->assertJsonPath('claimed', false);
});

test('notification matrix, role visibility, safe destinations and independent read and claim state are enforced', function () {
    $cashier = User::factory()->create();
    $otherCashier = User::factory()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $manager = User::factory()->create(['role' => 'manager']);
    $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $secondKitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $inactiveKitchen = User::factory()->create(['role' => User::KITCHEN_ROLE, 'status' => 'inactive']);
    $payload = kitchenOrderPayload();
    $orders = app(OrderService::class);
    $inbox = app(OrderNotificationService::class);
    $pay = fn (Order $order) => $this->actingAs($cashier)->post(route('restaurant.orders.pay', $order), [
        'payment_method' => 'cash', 'amount_received' => 60,
    ])->assertSessionHasNoErrors();
    $claim = fn ($notice) => route('restaurant.notifications.claim', $notice->id);
    $kinds = fn (User $user) => $user->notifications()->get()->map(fn ($notice) => $notice->data['kind'])->sort()->values()->all();

    $order = $orders->create($payload, $cashier);
    $this->assertDatabaseCount('notifications', 0);
    $pay($order);
    $inbox->paymentSaved($order, $cashier);
    expect($kinds($kitchen))->toBe(['eligible'])->and($kinds($secondKitchen))->toBe(['eligible'])
        ->and($kinds($inactiveKitchen))->toBe([])->and($kinds($cashier))->toBe([])->and($kinds($admin))->toBe([]);
    $notice = $kitchen->notifications()->sole();
    $otherNotice = $secondKitchen->notifications()->sole();
    $this->actingAs($kitchen)->postJson($claim($otherNotice))->assertNotFound();
    $sync = $this->getJson(route('restaurant.notifications.sync'))->assertOk()
        ->assertJsonPath('recent.0.alert_kind', 'eligible')->assertJsonPath('recent.0.visual_alert', true)
        ->assertJsonPath('recent.0.destination', route('kitchen.orders.show', $order->order_number))
        ->assertDontSee('Private customer');
    $this->getJson(route('restaurant.notifications.sync', ['revision' => $sync->json('revision')]))
        ->assertJsonPath('changed', false)->assertJsonMissingPath('recent');
    $this->postJson($claim($notice))->assertExactJson(['claimed' => true, 'alert_kind' => 'eligible']);
    $this->postJson($claim($notice))->assertJsonPath('claimed', false);
    expect($notice->refresh()->read_at)->toBeNull()->and($notice->alert_claimed_at)->not->toBeNull();
    $this->getJson(route('restaurant.notifications.sync', ['revision' => $sync->json('revision')]))
        ->assertJsonPath('changed', true)->assertJsonPath('unread_count', 1)->assertJsonPath('recent.0.alert_kind', null);
    $this->patchJson(route('restaurant.notifications.read', $notice->id))->assertJsonPath('read', true);
    expect($notice->refresh()->alert_claimed_at)->not->toBeNull();

    $orders->updateStatus($order, 'preparing', $manager, 'pending');
    expect($kinds($cashier))->toBe(['preparing'])->and($kinds($otherCashier))->toBe([]);
    $this->actingAs($secondKitchen)->postJson($claim($otherNotice))->assertJsonPath('claimed', false);
    $orders->updateStatus($order, 'ready', $admin, 'preparing');
    expect($kinds($cashier))->toBe(['preparing', 'ready'])->and($kinds($otherCashier))->toBe([]);
    $ready = $cashier->notifications()->where('event_key', 'order:'.$order->id.':ready')->sole();
    $this->actingAs($otherCashier)->postJson($claim($ready))->assertNotFound();
    $this->actingAs($cashier)->postJson($claim($ready))->assertJsonPath('alert_kind', 'ready');
    $orders->updateStatus($order, 'completed', $cashier, 'ready');
    expect($kinds($otherCashier))->toBe([]);

    $unpaid = $orders->create([...$payload, 'submission_key' => (string) Str::uuid()], $cashier);
    $orders->updateStatus($unpaid, 'cancelled', $admin, 'pending', 'unpaid');
    expect($kinds($cashier))->toBe(['cancelledUnpaid', 'preparing', 'ready'])->and($kinds($admin))->toBe([]);

    $paid = $orders->create([...$payload, 'submission_key' => (string) Str::uuid()], $cashier);
    $pay($paid);
    $orders->updateStatus($paid, 'preparing', $manager, 'pending');
    $orders->updateStatus($paid, 'cancelled', $manager, 'preparing', 'paid');
    expect($kinds($admin))->toBe(['cancelledPreparing'])->and($kinds($manager))->toBe([])
        ->and($kinds($otherCashier))->toBe([]);
    $adminNotice = $admin->notifications()->sole();
    $this->actingAs($admin)->getJson(route('restaurant.notifications.sync'))->assertJsonPath('recent.0.visual_alert', false);
    $this->postJson($claim($adminNotice))->assertJsonPath('claimed', false);
    $warning = $kitchen->notifications()->where('event_key', 'order:'.$paid->id.':cancelledPreparing')->sole();
    $this->actingAs($kitchen)->postJson($claim($warning))->assertJsonPath('alert_kind', 'cancellation');
    $this->patchJson(route('restaurant.notifications.read', $warning->id), ['open' => true])
        ->assertExactJson(['read' => false, 'destination' => null]);
    expect($warning->fresh()->read_at)->toBeNull();
    $this->patchJson(route('restaurant.notifications.read', $warning->id))->assertJsonPath('destination', null);
    $this->getJson(route('kitchen.orders.show', $paid->order_number))->assertNotFound();
});

test('alert claims reject expired, already-read and legacy records and old-role history is retained', function () {
    $cashier = User::factory()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $order = app(OrderService::class)->create(kitchenOrderPayload(), $cashier);
    $now = now();
    $this->travelTo($now);
    $this->actingAs($cashier)->post(route('restaurant.orders.pay', $order), ['payment_method' => 'cash', 'amount_received' => 60]);
    $notice = $kitchen->notifications()->sole();
    $claim = route('restaurant.notifications.claim', $notice->id);

    $this->travelTo($now->copy()->addSeconds(61));
    $this->actingAs($kitchen)->postJson($claim)->assertJsonPath('claimed', false);
    $this->getJson(route('restaurant.notifications.sync'))->assertJsonPath('recent.0.visual_alert', false);
    $this->travelTo($now->copy()->addSeconds(30));
    $this->patchJson(route('restaurant.notifications.read', $notice->id))->assertJsonPath('read', true);
    $this->postJson($claim)->assertJsonPath('claimed', false);
    expect($notice->refresh()->alert_claimed_at)->toBeNull();

    $legacy = $cashier->notifications()->create([
        'id' => (string) Str::uuid(), 'type' => 'legacy', 'data' => ['order_id' => $order->id, 'kind' => 'ready'],
    ]);
    $this->actingAs($cashier)->postJson(route('restaurant.notifications.claim', $legacy->id))->assertJsonPath('claimed', false);
    $this->actingAs($admin)->patch(route('restaurant.users.update', $cashier), [
        'name' => $cashier->name, 'email' => $cashier->email, 'role' => 'manager',
    ])->assertSessionHasNoErrors();
    $this->actingAs($cashier->refresh())->getJson(route('restaurant.notifications.sync'))->assertJsonPath('unread_count', 0);
    $this->patchJson(route('restaurant.notifications.read', $legacy->id))->assertNotFound();
    $this->patchJson(route('restaurant.notifications.read-all'))->assertOk();
    expect($legacy->refresh()->read_at)->toBeNull()->and($legacy->audience_role)->toBe('cashier');
});
