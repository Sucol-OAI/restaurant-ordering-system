<?php

use App\Models\AccountDeletionRequest;
use App\Models\ActivityLog;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\OrderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function businessDayReceipt(User $creator, string $paidAtUtc, int $value): Order
{
    $order = Order::create([
        'user_id' => $creator->id, 'order_number' => 'ORD-HISTORY-'.Str::ulid(),
        'order_type' => 'takeout', 'ordered_at' => '2023-01-01 01:00:00',
        'status' => 'completed', 'subtotal' => $value, 'total_amount' => $value,
    ]);
    $payment = $order->payment()->create([
        'paid_at' => $paidAtUtc, 'payment_method' => 'cash', 'amount_received' => $value, 'change_amount' => 0, 'status' => 'paid',
    ]);
    if (str_contains($paidAtUtc, '.')) {
        DB::table('payments')->where('id', $payment->id)->update(['paid_at' => $paidAtUtc]);
    }

    return $order;
}

test('placement, payment and historical views cross Manila midnight independently', function () {
    $cashier = User::factory()->create(['role' => 'cashier']);
    $admin = User::factory()->create(['role' => 'admin']);
    $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $table = RestaurantTable::factory()->create();
    $item = MenuItemVariant::factory()->create(['price' => 100]);
    $payload = [
        'order_type' => 'dine_in', 'table_selection' => $table->orderSelection(), 'submission_key' => (string) Str::uuid(),
        'items' => [['menu_item_id' => $item->menu_item_id, 'variant_id' => $item->id, 'quantity' => 1]],
    ];
    $orders = app(OrderService::class);
    $this->travelTo(Carbon::parse('2026-11-30 15:55:00', 'UTC'));
    $order = $orders->create($payload, $cashier);
    expect($order->order_number)->toMatch('/^ORD-20261130-[A-Z0-9]{5}$/');
    expect($order->ordered_at->toIso8601String())->toBe('2026-11-30T15:55:00+00:00');
    $this->actingAs($cashier)->get(route('dashboard'))->assertViewHas('orders', 1)->assertSee('Today · Nov 30, 2026');

    $this->travelTo(Carbon::parse('2026-11-30 16:05:00', 'UTC'));
    $this->post(route('restaurant.orders.pay', $order), ['payment_method' => 'cash', 'amount_received' => 120])->assertSessionHasNoErrors();
    expect($orders->create($payload, $cashier)->order_number)->toBe($order->order_number);
    expect($order->payment()->sole()->paid_at->toIso8601String())->toBe('2026-11-30T16:05:00+00:00');
    expect($table->refresh()->availability())->toBe('occupied');
    expect($table->activeOrders()->sole()->is($order))->toBeTrue();

    $this->get(route('dashboard'))->assertViewHas('orders', 0)->assertViewHas('pending', 1)
        ->assertViewHas('sales', fn ($sales) => (float) $sales === 100.0)->assertSee('Today · Dec 1, 2026');
    $placed = $this->get(route('restaurant.orders', ['date' => '2026-11-30', 'order' => $order->id]))->assertOk()
        ->assertSee(['Nov 30, 2026, 11:55 PM', 'Dec 1, 2026, 12:05 AM', '2026-11-30T16:05:00+00:00']);
    expect($placed->viewData('orders')->total())->toBe(1);
    $this->get(route('restaurant.orders', ['date' => '2026-12-01']))->assertViewHas('orders', fn ($page) => $page->isEmpty());

    $this->actingAs($admin)->get(route('restaurant.reports', ['preset' => 'today']))->assertViewHasAll(['from' => '2026-12-01', 'to' => '2026-12-01', 'paidCount' => 1]);
    $this->get(route('restaurant.reports', ['from' => '2026-11-30', 'to' => '2026-11-30']))->assertViewHas('paidCount', 0);
    $this->get(route('dashboard'))->assertViewHas('series', fn ($series) => $series->last() === ['label' => '1 Dec', 'value' => 100.0, 'orders' => 0]);
    $this->get(route('dashboard', ['day' => '2026-11-30']))->assertViewHas('series', fn ($series) => $series->last() === ['label' => '30 Nov', 'value' => 0.0, 'orders' => 1]);

    $this->actingAs($kitchen)->getJson(route('kitchen.orders.index'))->assertJsonPath('server_time', '2026-11-30T16:05:00+00:00')
        ->assertJsonPath('orders.0.ordered_at', '2026-11-30T15:55:00+00:00')->assertJsonPath('orders.0.can_start', true);

    $next = $orders->create(['order_type' => 'takeout', 'items' => $payload['items']], $cashier);
    expect($next->order_number)->toMatch('/^ORD-20261201-[A-Z0-9]{5}$/');
});

test('report day includes midnight and early morning with an exclusive next midnight', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $creator = User::factory()->create(['role' => 'cashier']);
    $fraction = DB::connection()->getDriverName() === 'sqlite' ? '.999999' : '';
    businessDayReceipt($creator, '2026-11-30 15:59:59'.$fraction, 8);
    foreach ([
        ['2026-11-30 16:00:00', 10], ['2026-11-30 16:00:01', 20], ['2026-11-30 23:59:59', 30],
        ['2026-12-01 00:00:00', 40], ['2026-12-01 00:00:01', 50], ['2026-12-01 15:59:59'.$fraction, 60],
    ] as [$time, $value]) {
        businessDayReceipt($creator, $time, $value);
    }
    businessDayReceipt($creator, '2026-12-01 16:00:00', 70);
    businessDayReceipt($creator, '2026-12-01 16:00:01', 80);
    $creator->update(['role' => User::KITCHEN_ROLE, 'status' => 'inactive']);
    $scope = ['from' => '2026-12-01', 'to' => '2026-12-01', 'staff' => $creator->id, 'section' => 'payments'];

    $screen = $this->actingAs($admin)->get(route('restaurant.reports', $scope))->assertOk()
        ->assertSee(['Kitchen Staff', '1 Dec 2026', '07:59', '08:00', '23:59', '₱210.00']);
    expect($screen->viewData('paidCount'))->toBe(6);
    expect($screen->viewData('trend')->pluck('value', 'label')->all())->toEqual(['1 Dec 2026' => 210.0]);
    $print = $this->get(route('restaurant.reports.print', $scope + ['payment_page' => 99]))->assertOk()->assertSee('₱210.00');
    expect($print->viewData('payments')->pluck('id')->all())->toBe($screen->viewData('payments')->pluck('id')->all());
    expect($print->viewData('orderValue'))->toBe($screen->viewData('orderValue'));

    $this->get(route('restaurant.reports', ['from' => '2026-11-30']))->assertViewHas('paidCount', 1);
    $this->get(route('restaurant.reports', ['from' => '2026-12-02']))->assertViewHas('paidCount', 2);
});

test('report chart buckets follow Philippine days, Monday weeks and calendar months at their boundaries', function (string $group, string $from, string $to, string $cutoff, array $expected) {
    $manager = User::factory()->create(['role' => 'manager']);
    $day = Carbon::parse($cutoff, 'UTC');
    businessDayReceipt($manager, $day->copy()->subSecond()->toDateTimeString(), 40);
    businessDayReceipt($manager, $day->toDateTimeString(), 60);

    $report = $this->actingAs($manager)->get(route('restaurant.reports', compact('from', 'to', 'group')))->assertOk();

    expect($report->viewData('trend')->pluck('value', 'label')->all())->toEqual($expected);
})->with([
    'leap day' => ['day', '2028-02-28', '2028-02-29', '2028-02-28 16:00:00', ['28 Feb 2028' => 40, '29 Feb 2028' => 60]],
    'Monday and year end' => ['week', '2023-12-31', '2024-01-01', '2023-12-31 16:00:00', ['Week of 25 Dec 2023' => 40, 'Week of 1 Jan 2024' => 60]],
    'month and year end' => ['month', '2026-12-31', '2027-01-01', '2026-12-31 16:00:00', ['Dec 2026' => 40, 'Jan 2027' => 60]],
]);

test('report presets use the current Manila date even while UTC is on the preceding date', function (string $preset, string $startDate) {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->travelTo(Carbon::parse('2026-11-30 16:00:00', 'UTC'));

    $this->actingAs($admin)->get(route('restaurant.reports', ['preset' => $preset]))
        ->assertOk()->assertViewHasAll(['from' => $startDate, 'to' => '2026-12-01']);
})->with([
    'week to date' => ['week', '2026-11-30'],
    'month to date' => ['month', '2026-12-01'],
    'last seven days' => ['rolling', '2026-11-25'],
]);

test('manager completion metric counts only the first completion within the selected Philippine day', function () {
    $manager = User::factory()->create(['role' => 'manager']);
    $first = businessDayReceipt($manager, '2026-11-28 05:00:00', 100);
    $previous = businessDayReceipt($manager, '2026-11-28 06:00:00', 200);
    foreach ([[$first, '2026-11-30 16:00:00'], [$first, '2026-11-30 17:00:00'], [$previous, '2026-11-30 15:59:59'], [$previous, '2026-11-30 16:10:00']] as [$order, $completedAt]) {
        $this->travelTo(Carbon::parse($completedAt, 'UTC'));
        ActivityLog::create([
            'user_id' => $manager->id, 'order_id' => $order->id, 'action' => 'order.status_changed',
            'description' => $order->order_number.' changed to completed', 'previous_status' => 'ready', 'resulting_status' => 'completed',
        ]);
    }

    $this->actingAs($manager)->get(route('dashboard'))->assertViewHasAll(['orders' => 0, 'completedOrders' => 1]);
    $this->get(route('dashboard', ['day' => '2026-11-30']))->assertViewHas('completedOrders', 1)->assertSee('Completed on 30 Nov');
});

test('activity filters preserve local dates, seconds and distinct identifiable staff within authorized scope', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $cashier = User::factory()->create(['role' => 'cashier']);
    $manager = User::factory()->create(['role' => 'manager']);
    $this->travelTo(Carbon::parse('2026-11-30 15:59:59', 'UTC'));
    ActivityLog::create(['user_id' => $manager->id, 'action' => 'payment.completed', 'description' => 'Previous day boundary']);
    $this->travelTo(Carbon::parse('2026-11-30 16:00:00', 'UTC'));
    ActivityLog::create(['user_id' => $cashier->id, 'actor_role' => 'cashier', 'action' => 'order.created', 'description' => 'Local midnight event']);
    ActivityLog::create(['actor_id' => $cashier->id, 'action' => 'payment.completed', 'description' => 'Same identifiable staff']);
    ActivityLog::create(['action' => 'payment.completed', 'description' => 'Unknown staff']);
    ActivityLog::create(['user_id' => $admin->id, 'action' => 'account_deletion.approved', 'description' => 'Restricted event']);
    $cashier->update(['role' => User::KITCHEN_ROLE]);

    $scope = ['from' => '2026-12-01', 'to' => '2026-12-01'];
    $this->actingAs($manager)->get(route('restaurant.logs', $scope))->assertOk()
        ->assertViewHasAll(['todayCount' => 3, 'todayStaffCount' => 1])
        ->assertSee(['Local midnight event', 'Unknown staff', '1 Dec 2026', '00:00:00', '2026-11-30T16:00:00+00:00'])
        ->assertSee('<th scope="col">Role</th>', false)
        ->assertSee('data-label="Role" aria-describedby="activity-role-note"', false)
        ->assertSeeText(['Cashier', 'Role shows the role recorded when the action was taken, when available.'])
        ->assertDontSee('data-label="Current role"', false)
        ->assertDontSee('Restricted event')->assertDontSee('Previous day boundary');
    $this->actingAs($admin)->get(route('restaurant.logs', ['date' => '2026-12-01']))
        ->assertViewHasAll(['todayCount' => 4, 'todayStaffCount' => 2])->assertSee('Restricted event');
    $this->get(route('restaurant.logs', ['to' => '2026-11-30']))->assertSee('Previous day boundary')->assertDontSee('Local midnight event');
});

test('kitchen alert freshness and single claims use elapsed time across Manila midnight', function () {
    $cashier = User::factory()->create(['role' => 'cashier']);
    $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $second = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $item = MenuItemVariant::factory()->create(['price' => 40]);
    $this->travelTo(Carbon::parse('2026-11-30 15:59:40', 'UTC'));
    $order = app(OrderService::class)->create(['order_type' => 'takeout', 'items' => [['menu_item_id' => $item->menu_item_id, 'variant_id' => $item->id, 'quantity' => 1]]], $cashier);
    $this->actingAs($cashier)->post(route('restaurant.orders.pay', $order), ['payment_method' => 'cash', 'amount_received' => 40])->assertSessionHasNoErrors();
    $notice = $kitchen->notifications()->sole();

    $this->travelTo(Carbon::parse('2026-11-30 16:00:10', 'UTC'));
    $this->actingAs($kitchen)->getJson(route('restaurant.notifications.sync'))
        ->assertJsonPath('alerts.0.created_at', '2026-11-30T15:59:40+00:00')->assertJsonPath('alerts.0.fresh_until', '2026-11-30T16:00:40+00:00');
    $this->get(route('restaurant.notifications'))->assertSee('Nov 30, 11:59 PM');
    $this->postJson(route('restaurant.notifications.claim', $notice->id))->assertJsonPath('claimed', true);
    $this->postJson(route('restaurant.notifications.claim', $notice->id))->assertJsonPath('claimed', false);

    $this->travelTo(Carbon::parse('2026-11-30 16:00:41', 'UTC'));
    $this->actingAs($second)->postJson(route('restaurant.notifications.claim', $second->notifications()->sole()->id))->assertJsonPath('claimed', false);
});

test('deletion requests preserve UTC instants and show both Manila dates across midnight', function () {
    $staff = User::factory()->create(['role' => 'cashier']);
    $reviewer = User::factory()->create(['role' => 'admin']);
    $deletions = app(AccountDeletionService::class);
    $this->travelTo(Carbon::parse('2026-11-30 15:59:00', 'UTC'));
    $request = $deletions->submit($staff, 'password', 'Boundary request');
    $this->travelTo(Carbon::parse('2026-11-30 16:01:00', 'UTC'));
    [$resolved, $changed] = $deletions->resolve($reviewer, $request, AccountDeletionRequest::REJECTED, 'Boundary decision');

    expect($changed)->toBeTrue();
    expect($resolved->resolved_at->toIso8601String())->toBe('2026-11-30T16:01:00+00:00');
    $this->actingAs($staff)->get(route('profile.edit'))->assertSee(['Nov 30, 2026, 11:59 PM', 'Dec 1, 2026, 12:01 AM']);
    $this->actingAs($reviewer)->get(route('account-deletion.show', $request))->assertSee(['Nov 30, 2026, 11:59 PM', 'Dec 1, 2026, 12:01 AM']);
});
