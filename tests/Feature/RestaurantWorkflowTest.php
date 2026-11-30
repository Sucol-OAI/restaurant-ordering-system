<?php

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

test('cashiers can place a sized dine-in order and the table remains occupied through fulfillment', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $table = RestaurantTable::factory()->create();
    $variant = MenuItemVariant::factory()->create(['label' => '22oz', 'price' => 55]);
    $checkout = route('restaurant.orders', ['view' => 'create']);
    $payload = [
        'customer_count' => 1, 'order_type' => 'dine_in',
        'table_selection' => $table->orderSelection(),
        'customer_name' => 'Walk-in Guest',
        'notes' => 'Bring water first',
        'items' => [[
            'menu_item_id' => $variant->menu_item_id, 'variant_id' => $variant->id,
            'quantity' => 2, 'instructions' => 'Less ice',
        ]],
    ];

    $this->actingAs($cashier)->get($checkout)->assertOk()->assertSee('22oz')->assertSee($table->label);
    $this->from($checkout)->post(route('restaurant.orders.store'), $payload)->assertSessionHasNoErrors();

    $order = Order::sole();
    $details = route('restaurant.orders', ['order' => $order->id]);
    expect($order->table_label)->toBe($table->label)
        ->and($order->notes)->toBe('Bring water first')
        ->and($order->total_amount)->toBe('110.00')
        ->and($table->activeOrders()->exists())->toBeTrue()
        ->and($order->items()->sole()->variant_label)->toBe('22oz')
        ->and($order->items()->sole()->instructions)->toBe('Less ice');
    $this->get($details)->assertOk()->assertSee('Less ice')->assertSee('Bring water first');
    $this->get(route('restaurant.orders', ['search' => $cashier->name]))->assertOk()->assertSee($order->order_number);
    $occupiedTable = RestaurantTable::withOccupancy()->findOrFail($table->id);
    $this->actingAs($manager)->patch(route('restaurant.tables.activation', $table), [
        'expected_status' => 'available', 'status' => 'inactive', 'status_revision' => $occupiedTable->statusRevision(),
    ])->assertSessionHasErrors('table');
    expect($occupiedTable->availability())->toBe('occupied');
    $this->actingAs($cashier);
    $this->from($checkout)->post(route('restaurant.orders.store'), [...$payload, 'table_selection' => $occupiedTable->orderSelection()])->assertSessionHasErrors('table_selection');
    $this->from($details)->patch(route('restaurant.orders.update', $order), ['status' => 'preparing', 'expected_status' => 'pending'])->assertForbidden();
    $this->actingAs($manager)->from($details)->patch(route('restaurant.orders.update', $order), [
        'status' => 'preparing', 'expected_status' => 'pending',
    ])->assertSessionHasErrors('status');

    $this->actingAs($cashier)->from($details)->post(route('restaurant.orders.pay', $order), ['payment_method' => 'cash', 'amount_received' => 150])
        ->assertSessionHasNoErrors();
    expect($order->payment()->sole()->change_amount)->toBe('40.00');
    expect($table->refresh()->availability())->toBe('occupied');
    foreach (['pending' => 'preparing', 'preparing' => 'ready', 'ready' => 'completed'] as $previous => $status) {
        $this->actingAs($status === 'completed' ? $cashier : $manager)->from($details)
            ->patch(route('restaurant.orders.update', $order), ['status' => $status, 'expected_status' => $previous])->assertSessionHasNoErrors();
        expect($table->refresh()->availability())->toBe('occupied');
    }

    $variant->update(['price' => 60]);
    expect($order->refresh()->status)->toBe('completed')
        ->and($table->activeOrders()->exists())->toBeFalse()
        ->and($order->items()->sole()->unit_price)->toBe('55.00');
    $this->actingAs($admin)->get(route('restaurant.reports'))->assertOk()
        ->assertSee('₱110.00')->assertSee('₱150.00')->assertSee('₱40.00');
    $this->get(route('restaurant.logs'))->assertOk()->assertSee($details);
});

test('dine-in requires an eligible table, and takeout never occupies one', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $table = RestaurantTable::factory()->inactive()->create();
    $variant = MenuItemVariant::factory()->create();
    $payload = ['customer_count' => 1, 'order_type' => 'dine_in', 'items' => [['menu_item_id' => $variant->menu_item_id, 'quantity' => 1]]];

    $this->actingAs($cashier)->post(route('restaurant.orders.store'), $payload)->assertSessionHasErrors('table_selection');
    $this->post(route('restaurant.orders.store'), [...$payload, 'table_selection' => '999999999999999999999:available:0'])->assertSessionHasErrors('table_selection');
    $this->post(route('restaurant.orders.store'), [...$payload, 'table_selection' => $table->id.':available:0'])->assertSessionHasErrors('table_selection');
    $this->post(route('restaurant.orders.store'), [...$payload, 'customer_count' => 1, 'order_type' => 'takeout', 'table_selection' => $table->orderSelection()])->assertSessionHasNoErrors();

    expect(Order::sole()->restaurant_table_id)->toBeNull();
});

test('prepared GCash details do not record payment and cancellation leaves the table occupied', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $table = RestaurantTable::factory()->create();
    $variant = MenuItemVariant::factory()->create(['price' => 55]);

    $this->actingAs($cashier)->post(route('restaurant.orders.store'), [
        'customer_count' => 1, 'order_type' => 'dine_in', 'table_selection' => $table->orderSelection(),
        'items' => [['menu_item_id' => $variant->menu_item_id, 'variant_id' => $variant->id, 'quantity' => 1]],
        'payment_method' => 'gcash',
    ])->assertSessionHas('prepared_payment.payment_method', 'gcash')->assertSessionHasNoErrors();

    $order = Order::sole();
    $payment = route('restaurant.orders.pay', $order);
    expect($order->payment()->exists())->toBeFalse();
    $this->post($payment, ['payment_method' => 'gcash'])->assertSessionHasErrors('qr_receipt_confirmed');
    $details = ['payment_method' => 'gcash', 'qr_receipt_confirmed' => '1'];
    $this->post($payment, $details)->assertSessionHasNoErrors();
    $this->post($payment, $details)->assertSessionHasErrors('payment');
    $this->actingAs($admin)->patch(route('restaurant.orders.update', $order), [
        'status' => 'cancelled', 'void_reason' => 'Order cancelled', 'current_password' => 'password', 'expected_status' => 'pending', 'expected_payment_status' => 'paid',
    ])->assertSessionHasNoErrors();

    expect($order->refresh()->status)->toBe('cancelled')
        ->and($order->payment()->sole()->reference_number)->toBeNull()
        ->and($table->activeOrders()->exists())->toBeFalse()
        ->and($table->refresh()->availability())->toBe('occupied');
});

test('order notifications stay scoped and cannot be marked read by another staff account', function () {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $otherCashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $item = MenuItemVariant::factory()->create();

    $this->actingAs($cashier)->post(route('restaurant.orders.store'), [
        'customer_count' => 1, 'order_type' => 'takeout',
        'items' => [['menu_item_id' => $item->menu_item_id, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();
    $order = Order::sole();
    $this->assertDatabaseCount('notifications', 0);
    $this->post(route('restaurant.orders.pay', $order), [
        'payment_method' => 'cash', 'amount_received' => 200,
    ])->assertSessionHasNoErrors();
    $this->actingAs($admin)->patch(route('restaurant.orders.update', $order), [
        'status' => 'cancelled', 'void_reason' => 'Order cancelled', 'current_password' => 'password', 'expected_status' => 'pending', 'expected_payment_status' => 'paid',
    ])->assertSessionHasNoErrors();
    $managerNotice = $manager->unreadNotifications()->sole();
    expect($managerNotice->data['kind'])->toBe('cancelledPaid')
        ->and($otherCashier->notifications()->count())->toBe(0)
        ->and($cashier->notifications()->count())->toBe(1);
    $adminNotice = $cashier->unreadNotifications()->sole();

    $this->actingAs($manager)->patch(route('restaurant.notifications.read', $adminNotice->id))->assertNotFound();
    $this->actingAs($cashier)->get(route('restaurant.notifications'))->assertOk()->assertSee($order->order_number)->assertSee('Mark read');
    $this->patch(route('restaurant.notifications.read', $adminNotice->id), ['history' => '1'])->assertRedirect(route('restaurant.notifications'));
    expect($cashier->unreadNotifications()->count())->toBe(0);
    $this->get(route('restaurant.notifications'))->assertOk()->assertDontSee('Mark read');

    $managerNotice = $manager->unreadNotifications()->sole();
    $this->actingAs($manager)->patch(route('restaurant.notifications.read', $managerNotice->id))
        ->assertRedirect(route('restaurant.orders', ['order' => $order->id]));
});

test('the cashier order finder searches the ledger and keeps the selected status', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $item = MenuItem::findOrFail(MenuItemVariant::factory()->create()->menu_item_id);

    $this->actingAs($cashier);
    foreach (['Audit guest', 'Other guest'] as $name) {
        $this->post(route('restaurant.orders.store'), [
            'customer_name' => $name,
            'customer_count' => 1, 'order_type' => 'takeout',
            'items' => [['menu_item_id' => $item->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
    }
    $order = Order::where('customer_name', 'Audit guest')->sole();

    $results = $this->get(route('dashboard', ['search' => $order->order_number, 'status' => 'pending']))->assertOk()->viewData('mobileOrders');
    expect($results->pluck('id')->all())->toBe([$order->id]);

    $results = $this->get(route('dashboard', ['search' => 'Audit guest', 'status' => 'ready']))->assertOk()->viewData('mobileOrders');
    expect($results->total())->toBe(0);

    $orderList = $this->get(route('restaurant.orders', ['search' => $item->name]))->assertOk()->viewData('orders');
    expect($orderList->total())->toBe(2);
});

test('the reports group saved sales by payment date and retain the approved controls', function () {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $variant = MenuItemVariant::factory()->create(['price' => 55]);
    $this->actingAs($admin);

    foreach ([1, 2] as $quantity) {
        $orderUrl = $this->post(route('restaurant.orders.store'), [
            'customer_count' => 1, 'order_type' => 'takeout',
            'items' => [['menu_item_id' => $variant->menu_item_id, 'variant_id' => $variant->id, 'quantity' => $quantity]],
        ])->assertSessionHasNoErrors()->headers->get('Location');
        parse_str(parse_url($orderUrl, PHP_URL_QUERY), $query);
        $order = Order::findOrFail($query['order']);

        $this->post(route('restaurant.orders.pay', $order), ['payment_method' => 'cash', 'amount_received' => 200])->assertSessionHasNoErrors();
        $order->payment()->update(['paid_at' => now()->setDate(2026, 11, $quantity === 1 ? 2 : 10)]);
    }

    $response = $this->get(route('restaurant.reports', [
        'from' => '2026-11-01', 'to' => '2026-11-15', 'group' => 'week', 'chart' => 'line', 'section' => 'menu',
        'rank' => 'revenue', 'payment_sort' => 'value',
    ]))->assertOk();

    expect($response->viewData('trend')->pluck('value')->all())->toBe([0, 55, 110])
        ->and($response->viewData('reportOptions')['section'])->toBe('menu')
        ->and($response->viewData('payments')->first()->order->total_amount)->toBe('110.00');
    $response->assertSee('Highest revenue')->assertSee('₱165.00');
});

test('protected workspaces enforce the approved role matrix', function (string $role, array $permitted, string $heading) {
    $staff = User::factory()->create(['role' => $role, 'status' => 'active']);
    $empty = $this->actingAs($staff)->get(route('dashboard', ['role' => 'admin']))->assertOk()->assertSee($heading);
    $empty->assertSee('Payment mix by count')->assertSee('0%')->assertSee('No orders yet.');
    if ($role === 'admin') {
        expect($empty->viewData('series')->pluck('value')->all())->toBe(array_fill(0, 7, 0.0));
        $empty->assertSee('Orders per day')->assertSee('View chart data');
    } elseif ($role === 'manager') {
        $empty->assertSee('No orders at this stage.')->assertSee('Recent service activity');
    } else {
        $empty->assertSee('No orders are ready to hand off.');
    }
    if ($role !== 'admin') {
        $this->get(route('dashboard'))->assertDontSee('Business overview');
    }
    $this->get(route('restaurant.orders'))->assertOk();
    $this->get(route('restaurant.orders', ['view' => 'create']))->assertOk();
    $this->get(route('profile.edit'))->assertOk();

    foreach (['users', 'menu', 'categories', 'tables', 'reports', 'logs'] as $screen) {
        $this->get(route('restaurant.'.$screen))->assertStatus(in_array($screen, $permitted, true) ? 200 : 403);
    }
})->with([
    'admin' => ['admin', ['users', 'menu', 'categories', 'tables', 'reports', 'logs'], 'Business overview'],
    'manager' => ['manager', ['users', 'menu', 'categories', 'tables', 'reports', 'logs'], 'Service overview'],
    'cashier' => ['cashier', ['tables', 'reports'], 'Order desk'],
]);

test('dashboard metric subtitles distinguish today from a selected date', function (string $role) {
    $staff = User::factory()->create(['role' => $role, 'status' => 'active']);
    $this->travelTo(Carbon::parse('2026-11-26 17:00:00', 'UTC'));
    $historicalDay = Carbon::parse('2026-11-26', 'Asia/Manila');

    $current = $this->actingAs($staff)->get(route('dashboard'))->assertOk()
        ->assertSee('Paid today')->assertSee('Placed today');
    $historical = $this->get(route('dashboard', ['day' => $historicalDay->toDateString()]))->assertOk()
        ->assertSee('Paid on '.$historicalDay->format('j M'))->assertSee('Placed on '.$historicalDay->format('j M'))
        ->assertDontSee('Paid today')->assertDontSee('Placed today');

    if ($role === 'manager') {
        $current->assertSee('Awaiting preparation')->assertSee('Completed today');
        $historical->assertSee('Awaiting preparation')->assertSee('Completed on '.$historicalDay->format('j M'))
            ->assertDontSee('Completed today');
    } else {
        $current->assertSee('Orders in progress');
        $historical->assertSee('Orders in progress');
    }

    if ($role === 'cashier') {
        $current->assertSee('Today · ');
        $historical->assertDontSee('Today · ');
    }
})->with(['admin', 'manager', 'cashier']);

test('dashboard metrics count placement, payment, and first completion on their own days', function () {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $day = Carbon::parse('2026-11-25 16:00:00', 'UTC');
    $yesterday = Carbon::parse('2026-11-25', 'Asia/Manila');
    $placeOrder = fn (string $number, string $orderedAt, string $status, int $value = 80): Order => Order::create([
        'user_id' => $manager->id, 'order_number' => $number, 'customer_count' => 1, 'order_type' => 'takeout', 'ordered_at' => $orderedAt,
        'status' => $status, 'subtotal' => $value, 'total_amount' => $value,
    ]);

    $placeOrder('ORD-20261125-PEND1', '2026-11-25 10:00:00', 'pending');
    $placeOrder('ORD-20261125-PREP1', '2026-11-25 10:00:00', 'preparing');
    $completedYesterday = $placeOrder('ORD-20261125-DONE1', '2026-11-25 11:00:00', 'ready', 35);
    $completedToday = $placeOrder('ORD-20261125-DONE2', '2026-11-25 12:00:00', 'ready');
    $completedTomorrow = $placeOrder('ORD-20261125-DONE3', '2026-11-25 13:00:00', 'ready');
    $placeOrder('ORD-20261126-PEND2', '2026-11-25 16:00:00', 'pending');
    $this->actingAs($manager);

    $this->travelTo($day->copy()->subSecond(), function () use ($completedYesterday): void {
        $this->post(route('restaurant.orders.pay', $completedYesterday), ['payment_method' => 'cash', 'amount_received' => 35])
            ->assertSessionHasNoErrors();
        $this->patch(route('restaurant.orders.update', $completedYesterday), ['status' => 'completed', 'expected_status' => 'ready'])->assertSessionHasNoErrors();
    });
    $this->travelTo($day->copy()->addDay(), function () use ($completedTomorrow): void {
        $this->patch(route('restaurant.orders.update', $completedTomorrow), ['status' => 'completed', 'expected_status' => 'ready'])->assertSessionHasNoErrors();
    });

    $this->travelTo($day, function () use ($manager, $yesterday, $completedToday, $completedYesterday): void {
        $this->post(route('restaurant.orders.pay', $completedToday), ['payment_method' => 'cash', 'amount_received' => 80])
            ->assertSessionHasNoErrors();
        $this->patch(route('restaurant.orders.update', $completedToday), ['status' => 'completed', 'expected_status' => 'ready'])->assertSessionHasNoErrors();
        foreach ([$completedToday, $completedYesterday] as $order) {
            ActivityLog::create([
                'user_id' => $manager->id,
                'action' => 'order.status_changed',
                'description' => $order->order_number.' changed to completed',
            ]);
        }

        $this->get(route('dashboard'))->assertOk()->assertViewHas('completedOrders', 1)
            ->assertSeeInOrder(['Pending orders', '>2<', 'Awaiting preparation', 'Completed orders', '>1<', 'Completed today'], false);
        $this->get(route('dashboard', ['day' => $yesterday->toDateString()]))->assertOk()
            ->assertViewHas('completedOrders', 1)->assertSee('Completed on '.$yesterday->format('j M'));

        foreach (['admin', 'manager'] as $role) {
            $staff = User::factory()->create(['role' => $role, 'status' => 'active']);
            $response = $this->actingAs($staff)->get(route('dashboard'))->assertOk()
                ->assertViewHas('sales', fn ($sales) => (float) $sales === 80.0)
                ->assertViewHas('orders', 1)
                ->assertSeeInOrder(['Paid order value', '₱80.00', 'Paid today', 'Orders placed', 'Placed today']);
            if ($role !== 'manager') {
                $response->assertViewHas('pending', 3)->assertSeeInOrder(['Active orders', '>3<', 'Orders in progress'], false);
            }
        }
        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->actingAs($cashier)->get(route('dashboard'))->assertViewHasAll(['sales' => 0, 'orders' => 0, 'pending' => 0]);
    });
});

test('the menu editor displays validation errors when a submitted size has invalid fields', function () {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $category = Category::create(['category_name' => 'Drinks']);
    $menu = route('restaurant.menu');

    $submission = [
        '_menu_form' => 'menu-create',
        'name' => 'Iced Tea',
        'category_id' => $category->id,
        'price' => 35,
        'variants_present' => '1',
        'variants' => [['label' => ['invalid'], 'price' => 45]],
    ];
    $this->actingAs($manager)->from($menu)->post(route('restaurant.menu.store'), $submission)
        ->assertRedirect($menu)->assertSessionHasErrors('variants.0.label')->assertSessionHasInput('_menu_form', 'menu-create');

    $page = $this->get($menu)->assertOk()->getContent();
    preg_match('/<dialog[^>]+id="menu-create"[^>]*>/', $page, $dialog);
    expect($dialog[0] ?? '')->toContain('data-reopen')
        ->and(str_contains($page, 'value="Iced Tea"'))->toBeTrue();
    $this->assertDatabaseMissing('menu_items', ['name' => 'Iced Tea']);
});

test('record actions honor historical links and the current staff role', function () {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $variant = MenuItemVariant::factory()->create();
    $item = MenuItem::findOrFail($variant->menu_item_id);
    $category = Category::findOrFail($item->category_id);

    $this->actingAs($cashier)->post(route('restaurant.orders.store'), [
        'customer_count' => 1, 'order_type' => 'takeout', 'items' => [['menu_item_id' => $item->id, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();
    $this->actingAs($admin)->delete(route('restaurant.menu.delete', $item))->assertSessionHasErrors('menu');
    $this->delete(route('restaurant.categories.delete', $category))->assertSessionHasErrors('category');
    $this->patch(route('restaurant.users.update', $admin), [
        'name' => $admin->name, 'email' => $admin->email, 'role' => 'cashier',
    ])->assertSessionHasErrors('staff');

    expect($admin->refresh()->role)->toBe('admin')
        ->and($item->fresh())->not->toBeNull()
        ->and($category->fresh())->not->toBeNull();

    $unlinked = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $this->delete(route('restaurant.users.delete', $admin))->assertSessionHasErrors('staff');
    $this->delete(route('restaurant.users.delete', $cashier))->assertSessionHasErrors('staff');
    $this->actingAs($cashier)->delete(route('restaurant.users.delete', $unlinked))->assertForbidden();
    $this->actingAs($admin)->delete(route('restaurant.users.delete', $unlinked))->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('users', ['id' => $unlinked->id]);
});

test('managers can create and edit Cashier accounts within the approved field and role boundaries', function () {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active', 'name' => 'Search Private Administrator']);
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active', 'name' => 'Search Counter Staff']);
    $menuItem = MenuItem::findOrFail(MenuItemVariant::factory()->create()->menu_item_id);
    $table = RestaurantTable::factory()->create();

    $this->actingAs($manager)->get(route('restaurant.users', ['search' => 'Search']))
        ->assertOk()->assertSee($cashier->name)->assertDontSee($admin->name)
        ->assertSee('Add Staff')->assertSee('staff-edit-'.$cashier->id)
        ->assertSee('staff-toggle-'.$cashier->id)->assertDontSee('staff-delete-'.$cashier->id)
        ->assertDontSee('staff-reset-'.$cashier->id);
    $this->post(route('restaurant.users.store'), [
        'name' => 'Night Cashier', 'email' => 'night-cashier@example.test', 'password' => 'initial-password',
    ])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('users', ['email' => 'night-cashier@example.test', 'role' => 'cashier', 'status' => 'active']);
    $this->post(route('restaurant.users.store'), [
        'name' => 'Restricted account', 'email' => 'restricted@example.test', 'password' => 'initial-password', 'role' => 'admin',
    ])->assertSessionHasErrors('role');
    $this->patch(route('restaurant.users.update', $cashier), ['name' => 'Updated Cashier'])->assertSessionHasNoErrors();
    $this->patch(route('restaurant.users.update', $cashier), [
        'name' => 'Rejected update', 'role' => 'admin', 'email' => 'different@example.test', 'password' => 'another-password',
        'status' => 'inactive', 'permissions' => ['admin'],
    ])->assertSessionHasErrors(['role', 'email', 'password', 'status', 'permissions']);
    expect($cashier->fresh()->name)->toBe('Updated Cashier')->and($cashier->fresh()->email)->toBe($cashier->email);
    $this->patch(route('restaurant.users.update', $admin), ['name' => 'Restricted edit'])->assertForbidden();
    $this->patch(route('restaurant.users.toggle', $admin))->assertForbidden();
    $this->patch(route('restaurant.users.toggle', $manager))->assertForbidden();
    $this->post(route('restaurant.users.reset-password', $cashier))->assertForbidden();
    $this->delete(route('restaurant.users.delete', $cashier))->assertForbidden();
    $this->delete(route('restaurant.menu.delete', $menuItem))->assertForbidden();
    $this->delete(route('restaurant.categories.delete', $menuItem->category))->assertForbidden();
    $this->delete(route('restaurant.tables.delete', $table))->assertForbidden();
    $this->assertModelExists($cashier);
    $this->assertModelExists($table);
    $this->assertModelExists($menuItem);
});

test('only an Admin can send a staff password reset link using the account email', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $reset = route('restaurant.users.reset-password', $cashier);

    $this->actingAs($cashier)->post($reset)->assertForbidden();
    Notification::assertNothingSent();
    $this->actingAs($admin)->post($reset, ['email' => 'alternate@example.test'])->assertSessionHasNoErrors();
    Notification::assertSentTo($cashier, ResetPassword::class);
    $this->assertDatabaseHas('password_reset_tokens', ['email' => $cashier->email]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'alternate@example.test']);
});

test('staff deactivation revokes every stored session and remembered login across reactivation', function (string $role) {
    config(['session.driver' => 'database']);
    $actor = User::factory()->create(['role' => $role, 'status' => 'active']);
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $sessionIds = [Str::random(40), Str::random(40)];
    $guard = Auth::guard('web');
    $recallerName = $guard->getRecallerName();
    $remembered = implode('|', [$cashier->id, $cashier->getRememberToken(), $cashier->getAuthPassword()]);
    foreach ($sessionIds as $sessionId) {
        DB::table('sessions')->insert([
            'id' => $sessionId, 'user_id' => $cashier->id, 'last_activity' => now()->timestamp,
            'payload' => base64_encode(json_encode([$guard->getName() => $cashier->id], JSON_THROW_ON_ERROR)),
        ]);
    }
    $toggle = route('restaurant.users.toggle', $cashier);

    $this->actingAs($actor)->patch($toggle, ['expected_status' => 'active'])->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('sessions', ['user_id' => $cashier->id]);
    expect($cashier->fresh()->status)->toBe('inactive')
        ->and($cashier->fresh()->getRememberToken())->not->toBe($cashier->getRememberToken());
    $this->actingAs($cashier->fresh())->get(route('restaurant.orders'))->assertForbidden();
    $this->post(route('login'), ['email' => $cashier->email, 'password' => 'password', 'remember' => 'on'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->actingAs($actor)->patch($toggle, ['expected_status' => 'inactive'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('users', ['id' => $cashier->id, 'status' => 'active']);
    Auth::forgetGuards();
    $this->withCookie(config('session.cookie'), $sessionIds[0])
        ->withCookie($recallerName, $remembered)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->post(route('login'), ['email' => $cashier->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($cashier);
})->with(['admin', 'manager']);

test('managers can maintain menu items and table availability within existing service rules', function () {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $this->actingAs($manager)->post(route('restaurant.categories.store'), ['category_name' => 'Lunch Specials'])->assertSessionHasNoErrors();
    $category = Category::sole();
    $this->patch(route('restaurant.categories.update', $category), ['category_name' => 'Lunch Service'])->assertSessionHasNoErrors();
    $menu = ['category_id' => $category->id, 'name' => 'Rice Bowl', 'price' => 170, 'is_available' => true];
    $this->post(route('restaurant.menu.store'), $menu)->assertSessionHasNoErrors();
    $menuItem = MenuItem::sole();
    $this->patch(route('restaurant.menu.update', $menuItem), ['price' => 175])->assertSessionHasNoErrors();
    $this->patch(route('restaurant.menu.toggle', $menuItem))->assertSessionHasNoErrors();
    expect($menuItem->refresh()->price)->toBe('175.00')
        ->and($menuItem->is_available)->toBeFalse();

    $this->post(route('restaurant.tables.store'), ['label' => 'Counter 7'])->assertSessionHasNoErrors();
    $table = RestaurantTable::sole();
    $this->patch(route('restaurant.tables.update', $table), ['label' => 'Counter 8'])->assertSessionHasNoErrors();
    $this->patch(route('restaurant.tables.activation', $table), [
        'expected_status' => 'available', 'status' => 'inactive', 'status_revision' => 0,
    ])->assertSessionHasNoErrors();
    expect($table->refresh()->label)->toBe('Counter 8')->and($table->availability())->toBe('inactive');
});

test('deactivating a category blocks new orders and preserves saved item availability and history', function () {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $item = MenuItem::findOrFail(MenuItemVariant::factory()->create()->menu_item_id);
    $disabled = MenuItem::create([
        'category_id' => $item->category_id, 'name' => 'Off-menu item', 'price' => 80, 'is_available' => false,
    ]);
    $order = fn (MenuItem $item): array => ['customer_count' => 1, 'order_type' => 'takeout', 'items' => [['menu_item_id' => $item->id, 'quantity' => 1]]];
    $create = route('restaurant.orders.store');
    $toggle = route('restaurant.categories.toggle', $item->category);
    $this->actingAs($cashier)->post($create, $order($item))->assertSessionHasNoErrors();
    $saved = Order::sole();

    $this->actingAs($manager)->patch($toggle)->assertSessionHasNoErrors();
    $this->get(route('dashboard'))->assertOk()->assertViewHas('availableCount', 0)
        ->assertViewHas('menuCount', 2);
    $this->get(route('restaurant.menu', ['availability' => '0']))->assertOk()->assertSee($item->name);
    $this->actingAs($cashier)->patch($toggle)->assertForbidden();
    $this->post($create, $order($item))->assertSessionHasErrors('order');
    $this->assertDatabaseCount('orders', 1);
    $this->get(route('restaurant.orders', ['order' => $saved->id]))->assertOk()->assertSee($item->name);

    $this->actingAs($manager)->patch($toggle)->assertSessionHasNoErrors();
    $this->actingAs($cashier)->post($create, $order($disabled))->assertSessionHasErrors('order');
    $this->post($create, $order($item))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('orders', 2);
    expect($item->refresh()->is_available)->toBeTrue()->and($disabled->refresh()->is_available)->toBeFalse();
});

test('manager reports and activity use operational records and omit restricted details', function () {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active', 'name' => 'Restricted Administrator']);
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $variant = MenuItemVariant::factory()->create(['price' => 75]);
    ActivityLog::create(['user_id' => $admin->id, 'action' => 'staff.updated', 'description' => 'Changed restricted staff record']);
    $this->actingAs($manager)->post(route('restaurant.orders.store'), [
        'customer_count' => 1, 'order_type' => 'takeout', 'items' => [['menu_item_id' => $variant->menu_item_id, 'variant_id' => $variant->id, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();
    $order = Order::sole();
    $this->post(route('restaurant.orders.pay', $order), ['payment_method' => 'cash', 'amount_received' => 100])->assertSessionHasNoErrors();
    $this->patch(route('restaurant.orders.update', $order), ['status' => 'preparing', 'expected_status' => 'pending'])->assertSessionHasNoErrors();

    $report = route('restaurant.reports', ['section' => 'payments']);
    $response = $this->get($report)->assertOk()->assertSee('Print report')->assertSee('₱75.00')
        ->assertSee('Gross tender')->assertSee('₱100.00')->assertSee('₱25.00')
        ->assertDontSee('data-label="Amount received"', false)->assertDontSee('data-label="Cash change"', false);
    expect(array_intersect(['amount_received', 'change_amount', 'reference_number'],
        array_keys($response->viewData('payments')->sole()->getAttributes())))->toBeEmpty();
    $log = route('restaurant.logs');
    $this->get($log)->assertOk()->assertViewHas('activityCount', 3)
        ->assertViewHas('events', fn ($events) => $events->sort()->values()->all() === ['order.created', 'order.status_changed', 'payment.completed'])
        ->assertSee($order->order_number)->assertDontSee('Changed restricted staff record')->assertDontSee($admin->name);
    $this->get(route('restaurant.logs', ['actor' => $admin->id, 'event' => 'staff.updated']))
        ->assertOk()->assertViewHas('logs', fn ($logs) => $logs->isEmpty());
    $this->actingAs($admin)->get($log)->assertOk()->assertViewHas('activityCount', 4)->assertSee('Changed restricted staff record');
    $this->get($report)->assertOk()->assertSee('Gross tender')->assertSee('₱100.00')->assertSee('₱25.00');
});

test('the report scope and secondary reset use applied dates and preserve the active presentation', function () {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $report = route('restaurant.reports');
    $options = [
        'section' => 'payments', 'group' => 'week', 'chart' => 'line', 'rank' => 'revenue', 'payment_sort' => 'oldest',
        'preset' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-07',
    ];

    $response = $this->actingAs($manager)->get(route('restaurant.reports', $options + ['method' => 'gcash', 'status' => 'completed', 'staff' => $manager->id]));

    $response->assertSeeInOrder(['Applied report scope', '1 Nov 2026', '7 Nov 2026', 'Payment method', 'GCash', 'Order status', 'Completed', 'Order creator', 'Account #'.$manager->id])
        ->assertSee('href="'.e(route('restaurant.reports', $options)).'#report-filter-trigger"', false)
        ->assertSee('Clear filters')
        ->assertDontSee('All payments');
    $this->get($report)->assertSee('All payments');
    $this->get(route('restaurant.reports', ['staff' => 0]))->assertSee('All payments')->assertDontSee('Account #0');
});

test('activity date validation restores the submitted filters and identifies the affected field', function () {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    ActivityLog::create(['user_id' => $manager->id, 'action' => 'order.created', 'description' => 'Created a test order']);
    $activity = route('restaurant.logs');

    $response = $this->actingAs($manager)->from($activity)->followingRedirects()->get(route('restaurant.logs', [
        'from' => '2026-11-07', 'to' => '2026-11-01', 'search' => 'test order', 'actor' => $manager->id, 'event' => 'order.created',
    ]));

    $response->assertSee('aria-describedby="activity-to-error"', false)
        ->assertSee('name="to" value="2026-11-01"', false)
        ->assertSee('value="test order"', false)
        ->assertSee('value="'.$manager->id.'" selected', false)
        ->assertSee('value="order.created" selected', false);
});

test('activity distinguishes a stale matching page from an empty filter result', function () {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    ActivityLog::create(['user_id' => $manager->id, 'action' => 'order.created', 'description' => 'Created a test order']);
    $filters = ['event' => 'order.created', 'actor' => $manager->id];

    $this->actingAs($manager)->get(route('restaurant.logs', $filters + ['page' => 999]))
        ->assertSee('This page is no longer available')
        ->assertSee('1 matching record')
        ->assertSee('href="'.e(route('restaurant.logs', $filters + ['page' => 1])).'"', false)
        ->assertDontSee('No matching records')->assertDontSee('Page 999');
    $this->get(route('restaurant.logs', $filters + ['page' => 999, 'search' => 'missing']))
        ->assertSee('No matching records')->assertDontSee('Go to first page');
});

test('activity search resolves friendly actions without changing matching by key, description, identifier or actor', function (string $search, string $action) {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active', 'name' => 'Taylor Service']);
    ActivityLog::create(['user_id' => $manager->id, 'action' => $action, 'description' => 'Saved receipt ORD-20261126-ABCDE']);
    $other = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    ActivityLog::create(['user_id' => $other->id, 'action' => 'order.cancelled', 'description' => 'Unrelated event']);

    $response = $this->actingAs($manager)->get(route('restaurant.logs', ['search' => $search]));

    $response->assertViewHas('logs', fn ($logs) => $logs->total() === 1 && $logs->items()[0]->action === $action);
})->with([
    'friendly order creation' => ['  ORDER CREATED  ', 'order.created'],
    'friendly status change' => ['Order status changed', 'order.status_changed'],
    'displayed payment label' => ['Payment recorded', 'payment.completed'],
    'payment completion label' => ['Payment completed', 'payment.completed'],
    'partial internal key' => ['status_changed', 'order.status_changed'],
    'full order identifier' => ['ORD-20261126-ABCDE', 'order.created'],
    'actor' => ['Taylor Service', 'order.created'],
    'description' => ['Saved receipt', 'order.created'],
]);

test('friendly activity search respects Manager scope and existing action, actor and date filters', function () {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $this->travelTo(Carbon::parse('2026-11-26 06:00:00', 'UTC'));
    ActivityLog::create(['user_id' => $manager->id, 'action' => 'order.created', 'description' => 'Recorded service event']);
    ActivityLog::create(['user_id' => $admin->id, 'action' => 'staff.updated', 'description' => 'Order created for staff training']);
    $search = ['search' => 'Order created'];

    $this->actingAs($manager)->get(route('restaurant.logs', $search))->assertViewHas('logs', fn ($logs) => $logs->total() === 1);
    foreach ([
        ['event' => 'payment.completed'], ['actor' => $admin->id], ['to' => '2026-11-25'],
    ] as $restriction) {
        $this->get(route('restaurant.logs', $search + $restriction))->assertViewHas('logs', fn ($logs) => $logs->isEmpty());
    }
    $this->get(route('restaurant.logs', ['search' => 'Order crea']))->assertViewHas('logs', fn ($logs) => $logs->isEmpty());
    $this->actingAs($admin)->get(route('restaurant.logs', $search))->assertViewHas('logs', fn ($logs) => $logs->total() === 2);
});

test('admin dashboard uses payment dates for sales and ranking and order dates for volume', function () {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $item = MenuItemVariant::factory()->create(['price' => 50]);
    $this->actingAs($admin);
    $day = now()->startOfDay();

    foreach ([$day->copy()->subDays(7), $day->copy()->subDays(6)] as $index => $paymentDate) {
        $this->post(route('restaurant.orders.store'), [
            'customer_count' => 1, 'order_type' => 'takeout', 'items' => [['menu_item_id' => $item->menu_item_id, 'variant_id' => $item->id, 'quantity' => $index + 1]],
        ])->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();
        $order->update(['ordered_at' => $paymentDate->copy()->subDay()]);
        $this->post(route('restaurant.orders.pay', $order), ['payment_method' => 'cash', 'amount_received' => 200])->assertSessionHasNoErrors();
        $order->payment()->update(['paid_at' => $paymentDate]);
    }

    $current = $this->get(route('dashboard', ['day' => $day->toDateString()]))->assertOk()
        ->assertDontSee('Selected day')->assertSee('View chart data')->assertSee('₱100.00 line revenue');
    expect($current->viewData('series')->sum('orders'))->toBe(0)
        ->and($current->viewData('series')->sum('value'))->toEqual(100.0)
        ->and((int) $current->viewData('bestSellers')->sole()->quantity)->toBe(2);

    $previous = $this->get(route('dashboard', ['day' => $day->toDateString(), 'period' => 'previous', 'chart' => 'columns']))
        ->assertOk()->assertSee('data-series="columns"', false)->assertSee('₱50.00 line revenue');
    expect($previous->viewData('series')->count())->toBe(7)
        ->and($previous->viewData('series')->sum('orders'))->toBe(2)
        ->and($previous->viewData('series')->sum('value'))->toEqual(50.0)
        ->and((int) $previous->viewData('bestSellers')->sole()->quantity)->toBe(1);
});

test('the cashier dashboard separates paid order value, tender and change and counts both payment methods', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $variant = MenuItemVariant::factory()->create(['price' => 75]);
    $this->actingAs($cashier);

    foreach (['cash', 'gcash', 'cash'] as $method) {
        $this->post(route('restaurant.orders.store'), [
            'customer_count' => 1, 'order_type' => 'takeout', 'items' => [['menu_item_id' => $variant->menu_item_id, 'variant_id' => $variant->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();
        $this->post(route('restaurant.orders.pay', $order), [
            'payment_method' => $method, 'amount_received' => $method === 'cash' ? 100 : 75,
            'qr_receipt_confirmed' => $method === 'gcash' ? '1' : null,
        ])->assertSessionHasNoErrors();
    }

    $this->get(route('dashboard'))->assertOk()->assertSee('₱225.00')->assertSee('₱275.00')->assertSee('₱50.00')
        ->assertSee('Cash sales')->assertSee('GCash sales')->assertSee('66.7%')->assertSee('33.3%');
});

test('the activity cards count distinct visible actors and tied timestamps keep every matching record in ID order', function (string $role) {
    $this->travelTo(now()->setDate(2026, 11, 26)->setTime(12, 0));
    $viewer = User::factory()->create(['role' => $role, 'status' => 'active']);
    [$firstActor, $secondActor, $restrictedActor] = User::factory()->count(3)->create(['name' => 'Same staff name']);
    $stamp = '2026-11-25 16:00:00';
    $first = ActivityLog::forceCreate(['user_id' => $firstActor->id, 'action' => 'order.created', 'description' => 'Tied activity one', 'created_at' => $stamp]);
    $second = ActivityLog::forceCreate(['user_id' => $firstActor->id, 'action' => 'payment.completed', 'description' => 'Tied activity two', 'created_at' => $stamp]);
    $third = ActivityLog::forceCreate(['user_id' => $secondActor->id, 'action' => ActivityLog::TABLE_STATUS_ACTION, 'description' => 'Tied activity three', 'created_at' => $stamp]);
    ActivityLog::forceCreate(['user_id' => null, 'action' => 'order.created', 'description' => 'System record', 'created_at' => $stamp]);
    ActivityLog::forceCreate(['user_id' => $restrictedActor->id, 'action' => 'staff.updated', 'description' => 'Restricted record', 'created_at' => $stamp]);
    ActivityLog::forceCreate(['user_id' => $restrictedActor->id, 'action' => 'order.created', 'description' => 'Previous day record', 'created_at' => '2026-11-25 15:59:59']);

    $response = $this->actingAs($viewer)->get(route('restaurant.logs', ['search' => 'Tied activity']));

    $response->assertOk()->assertSee('Staff activity today')->assertDontSee('Most recent activity')
        ->assertViewHas('todayCount', $role === 'admin' ? 5 : 4)
        ->assertViewHas('todayStaffCount', $role === 'admin' ? 3 : 2)
        ->assertViewHas('logs', fn ($logs) => $logs->getCollection()->modelKeys() === [$third->id, $second->id, $first->id])
        ->assertSeeInOrder(['Tied activity three', 'Tied activity two', 'Tied activity one'])
        ->assertSee('2026-11-26 00:00:00')->assertSee('2026-11-25T16:00:00+00:00');
})->with(['admin', 'manager']);
