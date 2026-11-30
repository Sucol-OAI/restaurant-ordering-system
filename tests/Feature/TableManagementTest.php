<?php

use App\Models\ActivityLog;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Services\ActivityLogService;

function tableStatusRequest(RestaurantTable $table, string $target): array
{
    $current = RestaurantTable::withOccupancy()->findOrFail($table->id);

    return ['expected_status' => $current->status, 'status' => $target, 'status_revision' => $current->statusRevision()];
}

test('active staff can use operational controls while administrative endpoints keep their role restrictions', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $inactive = User::factory()->create(['role' => 'cashier', 'status' => 'inactive']);
    $table = RestaurantTable::factory()->create(['label' => 'Window 1']);
    $directory = route('restaurant.tables');
    $status = route('restaurant.tables.status', $table);
    $activation = route('restaurant.tables.activation', $table);
    $delete = route('restaurant.tables.delete', $table);
    $seat = tableStatusRequest($table, 'occupied');

    $this->get($directory)->assertRedirect(route('login'));
    $this->patch($status, $seat)->assertRedirect(route('login'));
    $this->actingAs($inactive)->patch($status, $seat)->assertForbidden();
    $this->actingAs($inactive)->get($directory)->assertForbidden();
    $this->actingAs($cashier)->get($directory)->assertOk()->assertSee('Mark Occupied')
        ->assertDontSee('Add Table')->assertDontSee('Edit Table')->assertDontSee('Deactivate');
    $this->post(route('restaurant.tables.store'), ['label' => 'Forbidden'])->assertForbidden();
    $this->patch(route('restaurant.tables.update', $table), ['label' => 'Forbidden'])->assertForbidden();
    $this->patch($activation, tableStatusRequest($table, 'inactive'))->assertForbidden();
    $this->delete($delete)->assertForbidden();
    $this->patch($status, tableStatusRequest($table, 'inactive'))->assertSessionHasErrors('status');
    $this->get(route('restaurant.reports'))->assertOk();
    $this->get(route('restaurant.reports.print'))->assertOk();
    $this->get(route('restaurant.logs'))->assertForbidden();
    $this->from($directory)->patch($status, $seat)->assertSessionHasNoErrors();
    expect($table->refresh()->status)->toBe('occupied');

    $this->actingAs($manager)->get($directory)->assertOk()->assertSee('Add Table')->assertSee('Mark Available');
    $this->delete($delete)->assertForbidden();
    $this->patch($activation, tableStatusRequest($table, 'inactive'))->assertSessionHasErrors('expected_status');
    $this->actingAs($admin)->delete($delete)->assertSessionHasErrors('table');
    $this->patch($status, tableStatusRequest($table, 'available'))->assertSessionHasNoErrors();
    $this->patch($activation, tableStatusRequest($table, 'inactive'))->assertSessionHasNoErrors();
    expect($table->refresh()->status)->toBe('inactive');
    $this->patch($status, tableStatusRequest($table, 'occupied'))->assertSessionHasErrors('expected_status');
    $this->patch($activation, tableStatusRequest($table, 'available'))->assertSessionHasNoErrors();
    $this->delete($delete)->assertSessionHasNoErrors();
    $this->assertModelMissing($table);
});

test('operational status forms reject duplicates and stale revisions even after the table returns to the same state', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $table = RestaurantTable::factory()->create(['label' => 'Counter 3']);
    $status = route('restaurant.tables.status', $table);
    $seat = tableStatusRequest($table, 'occupied');
    $this->actingAs($cashier)->patch($status, $seat)->assertSessionHasNoErrors();
    $this->patch($status, $seat)->assertSessionHasErrors('table');
    $this->patch($status, tableStatusRequest($table, 'available'))->assertSessionHasNoErrors();
    $this->patch($status, $seat)->assertSessionHasErrors('table');

    $event = ActivityLog::where('action', ActivityLog::TABLE_STATUS_ACTION)->oldest('id')->firstOrFail();
    expect($table->refresh()->status)->toBe('available')
        ->and($event->user_id)->toBe($cashier->id)
        ->and($event->description)->toBe("Table #{$table->id} · Counter 3 changed from Available to Occupied.")
        ->and($event->created_at)->not->toBeNull();
    $this->assertDatabaseCount('activity_logs', 2);

    ActivityLog::create(['user_id' => $cashier->id, 'action' => 'staff.internal', 'description' => 'Unrelated protected event']);
    foreach (['admin', 'manager'] as $role) {
        $staff = User::factory()->create(['role' => $role, 'status' => 'active']);
        $this->actingAs($staff)->get(route('restaurant.logs', ['event' => ActivityLog::TABLE_STATUS_ACTION, 'search' => 'Counter 3']))
            ->assertOk()->assertSee('Table status changed')->assertSee($event->description);
        $logs = $this->get(route('restaurant.logs'))->assertOk();
        $role === 'admin' ? $logs->assertSee('Unrelated protected event') : $logs->assertDontSee('Unrelated protected event');
    }
});

test('a seated party can order after the prior order closes and only a clear table can be released', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $table = RestaurantTable::factory()->create(['label' => 'Corner 8']);
    $variant = MenuItemVariant::factory()->create();
    $selectionBeforeSeating = $table->orderSelection();
    $status = route('restaurant.tables.status', $table);
    $store = route('restaurant.orders.store');
    $payload = ['customer_count' => 1, 'order_type' => 'dine_in', 'items' => [['menu_item_id' => $variant->menu_item_id, 'quantity' => 1]]];
    $this->actingAs($cashier)->patch($status, tableStatusRequest($table, 'occupied'))->assertSessionHasNoErrors();
    $this->post($store, [...$payload, 'table_selection' => $selectionBeforeSeating])->assertSessionHasErrors('table_selection');
    $selection = RestaurantTable::withOccupancy()->findOrFail($table->id)->orderSelection();
    $this->get(route('restaurant.orders', ['view' => 'create']))->assertOk()->assertSee('Corner 8 · Seated party');
    $this->post($store, [...$payload, 'table_selection' => $selection])->assertSessionHasNoErrors();
    $this->post($store, [...$payload, 'table_selection' => $selection])->assertSessionHasErrors('table_selection');
    $this->get(route('restaurant.tables'))->assertSee('Active order in progress');
    $this->patch($status, tableStatusRequest($table, 'available'))->assertSessionHasErrors('table');
    $order = Order::sole();
    $this->actingAs($admin)->patch(route('restaurant.orders.update', $order), [
        'status' => 'cancelled', 'void_reason' => 'Order cancelled', 'current_password' => 'password', 'expected_status' => 'pending', 'expected_payment_status' => 'unpaid',
    ])->assertSessionHasNoErrors();
    $this->actingAs($cashier)->post($store, [...$payload, 'table_selection' => $selection])->assertSessionHasNoErrors();
    $followUp = $table->activeOrders()->sole();
    expect($followUp->table_label)->toBe('Corner 8')->and($followUp->order_number)->toMatch('/^ORD-\d{8}-[A-Z0-9]{5}$/');
    $this->actingAs($admin)->patch(route('restaurant.orders.update', $followUp), [
        'status' => 'cancelled', 'void_reason' => 'Order cancelled', 'current_password' => 'password', 'expected_status' => 'pending', 'expected_payment_status' => 'unpaid',
    ])->assertSessionHasNoErrors();
    $this->patch($status, tableStatusRequest($table, 'available'))->assertSessionHasNoErrors();
    $this->actingAs($admin)->delete(route('restaurant.tables.delete', $table))->assertSessionHasErrors('table');
    expect($table->refresh()->status)->toBe('available');
    $this->assertDatabaseCount('orders', 2);
    expect(ActivityLog::where('action', ActivityLog::TABLE_STATUS_ACTION)->count())->toBe(2);
});

test('dine-in creation by any staff role updates the table, dashboard, details and cart', function (string $role) {
    $staff = User::factory()->create(['role' => $role, 'status' => 'active']);
    $table = RestaurantTable::factory()->create(['label' => 'Booking 01']);
    RestaurantTable::factory()->create(['label' => 'Booking 02']);
    RestaurantTable::factory()->create(['label' => 'Booking 03', 'status' => 'occupied']);
    RestaurantTable::factory()->inactive()->create(['label' => 'Booking 04']);
    $variant = MenuItemVariant::factory()->create();
    $create = route('restaurant.orders', ['view' => 'create']);

    $this->actingAs($staff)->get($create)->assertOk()->assertSee('Booking 01');
    expect($table->refresh()->status)->toBe('available');

    $this->post(route('restaurant.orders.store'), [
        'customer_count' => 1, 'order_type' => 'dine_in', 'table_selection' => $table->orderSelection(),
        'items' => [['menu_item_id' => $variant->menu_item_id, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();
    expect($table->refresh()->status)->toBe('occupied');
    $order = Order::sole();

    $this->assertDatabaseHas('activity_logs', [
        'user_id' => $staff->id,
        'action' => ActivityLog::TABLE_STATUS_ACTION,
        'description' => "Table #{$table->id} · Booking 01 changed from Available to Occupied.",
    ]);
    $this->get(route('dashboard'))->assertOk()->assertDontSee('dash-table-availability', false);
    $directory = $this->get(route('restaurant.tables'))->assertOk()
        ->assertViewHas('counts', fn ($counts) => $counts->get('available') === 1
            && $counts->get('occupied') === 2 && $counts->get('inactive') === 1);
    $directoryDocument = new DOMDocument;
    $directoryDocument->loadHTML($directory->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $directoryElements = new DOMXPath($directoryDocument);
    $tableCard = "//article[@data-sync-key='{$table->id}'][header/h2[normalize-space(.)='Booking 01']]";
    $cardActions = "{$tableCard}/div[@class='table-card-actions']";
    expect($directoryElements->evaluate("normalize-space({$tableCard}/header/span)"))->toBe('Occupied')
        ->and($directoryElements->evaluate("count({$cardActions}/button[@data-dialog-open='table-view-{$table->id}'])"))->toBe(1.0)
        ->and($directoryElements->evaluate("count({$cardActions}/button[@disabled][not(@data-dialog-open)][contains(.,'Mark Available')])"))->toBe(1.0)
        ->and($directoryElements->evaluate("count({$cardActions}//button[@popovertarget])"))->toBe($role === 'cashier' ? 0.0 : 1.0)
        ->and($directoryElements->evaluate("count(//*[@id='table-release-{$table->id}'])"))->toBe(0.0);
    $details = "//*[@id='table-view-{$table->id}']";
    expect($directoryElements->evaluate("normalize-space({$details}//dt[.='Active order count']/following-sibling::dd)"))->toBe('1')
        ->and($directoryElements->evaluate("normalize-space({$details}//a)"))->toBe($order->order_number);
    $directory->assertSee('Complete or cancel active orders before releasing this table.');
    if ($role === 'cashier') {
        $directory->assertDontSee('Add Table')->assertDontSee('Edit Table')->assertDontSee('Deactivate');
    }

    $cart = $this->get($create)->assertOk()->assertDontSee('New seating');
    $cartDocument = new DOMDocument;
    $cartDocument->loadHTML($cart->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $cartElements = new DOMXPath($cartDocument);
    $selector = '//select[@name="table_selection"]';
    expect($cartElements->evaluate("normalize-space({$selector}/optgroup[@label='Available']/option)"))->toBe('Booking 02')
        ->and($cartElements->evaluate("count({$selector}/optgroup[@label='Occupied']/option[@disabled][contains(.,'Booking 01 · Active order')])"))->toBe(1.0)
        ->and($cartElements->evaluate("count({$selector}/optgroup[@label='Occupied']/option[not(@disabled)][contains(.,'Booking 03 · Seated party')])"))->toBe(1.0)
        ->and($cartElements->evaluate("count({$selector}/optgroup[@label='Inactive']/option[@disabled][normalize-space(.)='Booking 04'])"))->toBe(1.0);
})->with(['admin', 'manager', 'cashier']);

test('a failed dine-in transaction rolls back the order, table status, and table event', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $table = RestaurantTable::factory()->create();
    $variant = MenuItemVariant::factory()->create();
    $logs = $this->partialMock(ActivityLogService::class);
    $logs->shouldReceive('recordOrder')->once()->andThrow(new RuntimeException('Order trail failed'));
    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($cashier)->post(route('restaurant.orders.store'), [
        'customer_count' => 1, 'order_type' => 'dine_in', 'table_selection' => $table->orderSelection(),
        'items' => [['menu_item_id' => $variant->menu_item_id, 'quantity' => 1]],
    ]))->toThrow(RuntimeException::class, 'Order trail failed');

    expect($table->refresh()->status)->toBe('available');
    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('activity_logs', 0);
});

test('directory filters and counts use persisted states and reconciliation is explicit and repeatable', function () {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $activeTable = RestaurantTable::factory()->create(['label' => 'Legacy Patio']);
    $inactiveTable = RestaurantTable::factory()->inactive()->create(['label' => 'Closed Bar']);
    $variant = MenuItemVariant::factory()->create();
    $this->actingAs($admin)->post(route('restaurant.orders.store'), [
        'customer_count' => 1, 'order_type' => 'dine_in', 'table_selection' => $activeTable->orderSelection(),
        'items' => [['menu_item_id' => $variant->menu_item_id, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();
    $activeTable->refresh()->update(['status' => 'available']);
    $activeOrder = Order::sole();
    $activeOrder->update(['restaurant_table_id' => $inactiveTable->id]);
    $this->artisan('tables:reconcile-occupancy', ['--apply' => true, '--actor' => $admin->id])
        ->expectsOutputToContain('Closed Bar')->assertFailed();
    $activeOrder->update(['restaurant_table_id' => $activeTable->id]);

    $this->get(route('restaurant.tables', ['status' => 'available', 'search' => 'Patio']))->assertOk()
        ->assertViewHas('counts', fn ($counts) => $counts->get('available') === 1 && $counts->get('inactive') === 1)
        ->assertSee('Legacy Patio')->assertDontSee('Closed Bar');
    $this->artisan('tables:reconcile-occupancy')->expectsOutput('1 tables would be marked Occupied.')->assertSuccessful();
    expect($activeTable->refresh()->status)->toBe('available');
    $this->artisan('tables:reconcile-occupancy', ['--apply' => true, '--actor' => $admin->id])
        ->expectsOutput('1 tables marked Occupied.')->assertSuccessful();
    $this->artisan('tables:reconcile-occupancy', ['--apply' => true, '--actor' => $admin->id])
        ->expectsOutput('0 tables marked Occupied.')->assertSuccessful();
    $this->get(route('restaurant.tables', ['status' => 'occupied']))->assertOk()
        ->assertViewHas('counts', fn ($counts) => $counts->get('occupied') === 1)
        ->assertSee('Legacy Patio')->assertDontSee('Closed Bar');
    expect(ActivityLog::where('action', ActivityLog::TABLE_STATUS_ACTION)->count())->toBe(2);
});
