<?php

use App\Models\ActivityLog;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Carbon;

function reportOrder(User $staff, string $reference, array $data = []): Order
{
    return Order::create($data + [
        'user_id' => $staff->id, 'order_number' => 'REPORT-'.$reference,
        'ordered_at' => '2026-11-29 15:45:00', 'status' => 'completed',
        'order_type' => 'takeout', 'customer_count' => 2,
        'customer_name' => 'Private Fixture Customer', 'notes' => 'Private Fixture Notes',
        'subtotal' => '9876.54', 'discount_amount' => 0, 'total_amount' => '9876.54',
    ]);
}

function reportEvent(Order $order, string $status, string $time, array $data = []): void
{
    $event = new ActivityLog($data + [
        'action' => 'order.status_changed', 'order_id' => $order->id,
        'order_reference' => $order->order_number, 'resulting_status' => $status,
        'description' => $order->order_number.' changed to '.$status,
        'actor_name' => 'Private Fixture Transition Actor',
    ]);
    $event->created_at = $time;
    $event->save();
}

function reportPayment(Order $order, array $data = []): void
{
    $order->payment()->create($data + [
        'status' => 'paid', 'paid_at' => '2026-11-29 15:50:00', 'payment_method' => 'credit_card',
        'reference_number' => 'PRIVATE-TERMINAL-671', 'amount_received' => 9876.54,
    ]);
}

function reportLine(Order $order, string $itemName, int $quantity = 1, ?string $variant = null, ?int $menuItemId = null): int
{
    $menuItemId ??= MenuItemVariant::factory()->create()->menu_item_id;
    $order->items()->create([
        'menu_item_id' => $menuItemId, 'menu_item_name' => $itemName, 'variant_label' => $variant,
        'quantity' => $quantity, 'unit_price' => 9876.54, 'subtotal' => 9876.54,
    ]);

    return $menuItemId;
}

function reportDate(array $filters = []): array
{
    return $filters + ['from' => '2026-11-30', 'to' => '2026-11-30'];
}

test('operational report pages and print enforce role and data scope while existing reports stay available', function (string $role) {
    $actor = User::factory()->create(['role' => $role]);
    $owner = $role === 'cashier' ? $actor : User::factory()->create();
    $other = User::factory()->create();
    $order = reportOrder($owner, 'VISIBLE');
    reportLine($order, 'Saved Milk Tea', 2, 'Large');
    reportPayment($order, ['paid_at' => '2026-11-29 16:00:00']);
    reportEvent($order, 'preparing', '2026-11-29 15:55:00');
    reportEvent($order, 'ready', '2026-11-29 16:05:00');
    reportEvent($order, 'completed', '2026-11-29 16:15:00');
    reportEvent(reportOrder($other, 'PEER', ['customer_count' => 73]), 'completed', '2026-11-29 17:00:00');

    foreach (['restaurant.reports', 'restaurant.reports.print'] as $route) {
        $response = $this->actingAs($actor)->get(route($route, reportDate(['section' => 'customers', 'staff' => $other->id])));
        if ($role === 'kitchen_staff') {
            $response->assertForbidden();
        } else {
            $response->assertOk()->assertSee('Customer Analytics')->assertViewHas('report', function (array $report) use ($role): bool {
                return (int) $report['volume']['takeout']->customers === ($role === 'cashier' ? 2 : 75)
                    && isset($report['spend']) === ($role !== 'cashier');
            });
        }
    }

    foreach (['/kitchen/reports', '/kitchen/reports/print'] as $path) {
        $this->get($path.'?section=history')->assertNotFound();
    }

    foreach (['restaurant.reports', 'restaurant.reports.print'] as $route) {
        $response = $this->get(route($route, reportDate(['section' => 'payments'])));
        if ($role === 'kitchen_staff') {
            $response->assertForbidden()->assertDontSee('Payment reconciliation');
        } else {
            $response->assertOk()->assertSee('Payment reconciliation')->assertDontSee('/kitchen/reports');
        }
    }
})->with(['admin', 'manager', 'cashier', 'kitchen_staff']);

test('payment mix uses the recorder for cashiers while sales and the ledger continue to use the order creator', function () {
    $this->travelTo(Carbon::parse('2026-11-29 17:00:00', 'UTC'));
    $admin = User::factory()->create(['role' => 'admin']);
    $manager = User::factory()->create(['role' => 'manager', 'name' => 'Reconciliation Manager']);
    $cashier = User::factory()->create(['role' => 'cashier']);
    $peer = User::factory()->create(['role' => 'cashier']);

    $order = fn (User $owner, string $reference, int $value, string $status = 'completed'): Order => reportOrder($owner, $reference, [
        'ordered_at' => '2026-11-29 16:00:00', 'subtotal' => $value, 'total_amount' => $value, 'status' => $status,
    ]);
    $managerRecorded = $order($cashier, 'MANAGER-RECORDED', 30, 'pending');
    $this->actingAs($manager)->post(route('restaurant.orders.pay', $managerRecorded), [
        'payment_method' => 'cash', 'amount_received' => 50,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $otherOwner = $order($peer, 'OTHER-OWNER', 40, 'pending');
    $card = ['payment_method' => 'credit_card', 'amount_received' => 40, 'card_network' => 'BDO', 'reference_number' => 'PRIVATE-CARD-341'];
    $this->actingAs($cashier)->post(route('restaurant.orders.pay', $otherOwner), $card)->assertNotFound();
    expect($otherOwner->payment()->exists())->toBeFalse();

    // A payment recorded before a role change can belong to the current cashier without changing order visibility.
    $cashier->update(['role' => 'manager']);
    $this->actingAs($cashier)->post(route('restaurant.orders.pay', $otherOwner), $card)
        ->assertRedirect()->assertSessionHasNoErrors();
    $cashier->update(['role' => 'cashier']);
    expect($managerRecorded->payment()->sole()->recorded_by)->toEqual($manager->id)
        ->and($otherOwner->payment()->sole()->recorded_by)->toEqual($cashier->id);

    foreach ([
        ['SELF-RECORDED', $cashier, 60, 70, '2026-11-29 16:00:00'],
        ['PEER-RECORDED', $peer, 90, 100, '2026-11-30 15:59:59'],
        ['MISSING-RECORDER', null, 110, 120, '2026-11-29 18:00:00'],
        ['BEFORE-RANGE', $cashier, 1000, 1010, '2026-11-29 15:59:59'],
        ['AFTER-RANGE', $cashier, 2000, 2010, '2026-11-30 16:00:00'],
    ] as [$reference, $recorder, $value, $tender, $paidAt]) {
        reportPayment($order($cashier, $reference, $value), [
            'recorded_by' => $recorder?->id, 'recorded_by_name' => $recorder?->name,
            'payment_method' => 'cash', 'paid_at' => $paidAt, 'amount_received' => $tender, 'change_amount' => $tender - $value,
        ]);
    }
    reportPayment($order($cashier, 'REFUNDED', 25, 'cancelled'), [
        'recorded_by' => $manager->id, 'recorded_by_name' => $manager->name, 'payment_method' => 'gcash',
        'paid_at' => '2026-11-29 16:15:00', 'status' => 'refunded', 'refunded_at' => '2026-11-29 16:30:00', 'amount_received' => 25,
    ]);

    $dates = reportDate(['section' => 'payments']);
    $ledgerFields = ['amount_received', 'change_amount', 'recorded_by_name'];
    foreach ([$admin, $manager, $cashier] as $actor) {
        $self = $actor->role === 'cashier';
        $this->actingAs($actor);
        foreach (['restaurant.reports', 'restaurant.reports.print'] as $route) {
            $response = $this->get(route($route, $dates))->assertOk()
                ->assertSee('Payment reconciliation')
                ->assertSee('₱'.($self ? '110.00' : '405.00'))
                ->assertSee('₱'.($self ? '10.00' : '50.00'))
                ->assertDontSee('PRIVATE-CARD-341');
            $response->assertViewHas('grossTender', $self ? 110 : 405)
                ->assertViewHas('cashChange', $self ? 10 : 50)
                ->assertViewHas('orderValue', $self ? 315 : 355)
                ->assertViewHas('paidCount', $self ? 5 : 6)
                ->assertViewHas('refundCount', 1)
                ->assertViewHas('refundValue', 25)
                ->assertViewHas('netSales', $self ? 290 : 330);
            expect($response->viewData('parts')->all())->toBe(['cash' => $self ? 1 : 4, 'credit_card' => 1, 'gcash' => $self ? 0 : 1])
                ->and($response->viewData('methodTotals')->get('cash'))->toEqual([
                    'count' => $self ? 1 : 4, 'value' => $self ? 60 : 290, 'received' => $self ? 70 : 340, 'change' => $self ? 10 : 50,
                ]);
            $ledger = $response->viewData('payments');
            expect($ledger->pluck('order.order_number')->all())
                ->toContain('REPORT-MANAGER-RECORDED', 'REPORT-MISSING-RECORDER', 'REPORT-PEER-RECORDED')
                ->not->toContain('REPORT-BEFORE-RANGE', 'REPORT-AFTER-RANGE');
            expect($response->viewData('orderHistory')->pluck('order_number')->all())->toContain('REPORT-BEFORE-RANGE', 'REPORT-AFTER-RANGE');
            if ($actor->isAdmin()) {
                expect($ledger->first()->getAttributes())->toHaveKeys($ledgerFields);
                $response->assertSee('Paid to Reconciliation Manager')->assertSee('data-label="Created by"', false);
            } else {
                expect(array_intersect($ledgerFields, array_keys($ledger->first()->getAttributes())))->toBeEmpty();
                $response->assertDontSee('Paid to Reconciliation Manager')->assertDontSee('data-label="Created by"', false)
                    ->assertDontSee('data-label="Amount received"', false)->assertDontSee('data-label="Cash change"', false);
            }
            if ($self) {
                $response->assertSee('By number of payments you recorded')->assertSee('For orders you created')
                    ->assertSeeText('50%')->assertDontSee('REPORT-OTHER-OWNER');
            } else {
                $response->assertSee('REPORT-OTHER-OWNER');
            }
        }
    }

    foreach (['restaurant.reports', 'restaurant.reports.print'] as $route) {
        $this->actingAs($cashier)->get(route($route, $dates + ['staff' => $peer->id, 'recorded_by' => $peer->id]))
            ->assertOk()->assertViewHas('grossTender', 110)->assertDontSee('REPORT-OTHER-OWNER');
        $this->get(route($route, $dates + ['method' => 'credit_card', 'status' => 'pending']))
            ->assertOk()->assertSee('₱40.00')->assertSee('No payments in this range')->assertDontSee('REPORT-OTHER-OWNER')
            ->assertViewHas('grossTender', 40)->assertViewHas('paidCount', 0);
        $this->get(route($route, ['from' => '2026-12-01', 'section' => 'payments']))
            ->assertOk()->assertViewHas('grossTender', 2010);
        $this->actingAs($peer)->get(route($route, $dates))
            ->assertOk()->assertViewHas('grossTender', 100)->assertViewHas('paidCount', 1);
    }

    $this->actingAs($cashier)->getJson(route('restaurant.orders', ['order' => $otherOwner]), ['X-Workspace-Scope' => 'order-details'])
        ->assertNotFound();
});

test('guest and inactive identities cannot open operational reports', function () {
    foreach (['restaurant.reports', 'restaurant.reports.print'] as $route) {
        $this->get(route($route, ['section' => 'payments']))->assertRedirect(route('login'));
    }
    foreach (['/kitchen/reports', '/kitchen/reports/print'] as $path) {
        $this->get($path)->assertNotFound();
    }

    $this->actingAs(User::factory()->create(['role' => 'cashier', 'status' => 'inactive']));
    $this->get(route('restaurant.reports.print', ['section' => 'payments']))->assertForbidden();
    $this->get('/kitchen/reports/print')->assertNotFound();
});

test('the kitchen dashboard counts the first valid Ready milestone on the Manila business date', function () {
    $owner = User::factory()->create();
    $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
    $order = reportOrder($owner, 'MIDNIGHT');
    reportPayment($order);
    reportLine($order, 'Tacos', 2);
    reportLine($order, 'Fries', 3);
    reportEvent($order, 'preparing', '2026-11-29 15:55:00', ['previous_status' => 'pending']);
    reportEvent($order, 'ready', '2026-11-29 15:51:00', ['previous_status' => 'pending']);
    reportEvent($order, 'ready', '2026-11-29 16:01:00', ['previous_status' => 'preparing']);
    reportEvent($order, 'ready', '2026-11-30 16:01:00');
    reportEvent($order, 'completed', '2026-11-29 16:07:00');

    $cancelled = reportOrder($owner, 'CANCELLED', ['status' => 'cancelled']);
    reportPayment($cancelled, ['paid_at' => '2026-11-29 16:00:00', 'status' => 'refunded', 'refunded_at' => '2026-11-29 16:03:00']);
    reportEvent($cancelled, 'preparing', '2026-11-29 16:00:00');
    reportEvent($cancelled, 'cancelled', '2026-11-29 16:02:00');
    reportEvent($cancelled, 'ready', '2026-11-29 16:04:00');
    $missingStart = reportOrder($owner, 'LEGACY', ['status' => 'ready']);
    reportEvent($missingStart, 'ready', '2026-11-29 16:25:00', ['order_id' => null, 'order_reference' => null, 'resulting_status' => null]);
    reportEvent(reportOrder($owner, 'UNMATCHED', ['status' => 'ready']), 'ready', '2026-11-29 16:05:00',
        ['order_id' => null, 'order_reference' => null, 'resulting_status' => null, 'description' => 'report-unmatched changed to ready']);

    reportPayment(reportOrder($owner, 'PAID-WAITING', ['status' => 'pending']), ['paid_at' => '2026-11-29 17:00:00']);

    $this->actingAs($kitchen);
    $this->travelTo(Carbon::parse('2026-11-29 16:00:00', 'UTC'));
    $this->get(route('kitchen.dashboard'))
        ->assertOk()->assertViewHas('preparedToday', ['orders' => 2, 'items' => 5]);
    foreach (['2026-11-29 15:59:59', '2026-11-30 16:00:00'] as $day) {
        $this->travelTo(Carbon::parse($day, 'UTC'));
        $this->get(route('kitchen.dashboard'))
            ->assertOk()->assertViewHas('preparedToday', ['orders' => 0, 'items' => 0]);
    }
});

test('operational trends honor Monday and month boundaries and label partial intervals', function () {
    $staff = User::factory()->create(['role' => 'admin']);
    $sunday = reportOrder($staff, 'SUNDAY', ['customer_count' => 3]);
    reportEvent($sunday, 'completed', '2026-11-29 15:59:59');
    $monday = reportOrder($staff, 'MONDAY', ['customer_count' => 4]);
    reportEvent($monday, 'completed', '2026-11-29 16:00:00');
    $december = reportOrder($staff, 'DECEMBER', ['customer_count' => 5]);
    reportEvent($december, 'completed', '2026-11-30 16:00:00');

    $range = ['section' => 'customers', 'from' => '2026-11-29', 'to' => '2026-12-01'];
    $this->actingAs($staff)->get(route('restaurant.reports', $range + ['group' => 'week']))
        ->assertOk()->assertViewHas('report', fn (array $report) => array_column($report['trend'], 'takeout') === [3, 9]
            && array_column($report['trend'], 'partial') === [true, true]);
    $this->get(route('restaurant.reports', $range + ['group' => 'month']))
        ->assertOk()->assertViewHas('report', fn (array $report) => array_column($report['trend'], 'takeout') === [7, 5]
            && array_column($report['trend'], 'partial') === [true, true]);
});

test('customer coverage and net spend use matching completed counts and the refund boundary', function () {
    $manager = User::factory()->create(['role' => 'manager']);
    $fixtures = [
        ['2026-11-30 15:59:59', 4, 'dine_in', 'inside-refund'],
        ['2026-11-30 16:00:00', 2, 'dine_in', 'outside-refund'],
        [null, 3, 'dine_in', 'bad-payment'],
        [null, 5, 'takeout', 'paid'],
        [null, null, 'dine_in', 'null-count'],
        [null, 0, 'dine_in', 'zero-count'],
        [null, 1001, 'dine_in', 'out-of-range'],
    ];
    foreach ($fixtures as [$refund, $count, $type, $key]) {
        $order = reportOrder($manager, $key, ['customer_count' => $count, 'order_type' => $type, 'table_label' => $type === 'dine_in' ? 'Same table' : null]);
        reportEvent($order, 'completed', '2026-11-29 16:20:00');
        reportPayment($order, [
            'status' => $refund ? 'refunded' : 'paid', 'refunded_at' => $refund,
            'paid_at' => $key === 'bad-payment' ? '2026-11-29 16:25:00' : '2026-11-29 15:55:00',
        ]);
    }
    reportOrder($manager, 'UNDATED');
    reportEvent(reportOrder($manager, 'PRECEDING'), 'completed', '2026-11-29 15:55:00');
    foreach (['pending', 'preparing', 'ready', 'cancelled'] as $status) {
        reportEvent(reportOrder($manager, 'state-'.$status, ['status' => $status]), 'completed', '2026-11-29 16:30:00');
    }

    $this->actingAs($manager)->get(route('restaurant.reports', reportDate(['section' => 'customers'])))
        ->assertOk()->assertSee('Peak customer handoff hours')->assertSee('Older takeout counts')
        ->assertViewHas('report', fn ($report) => (int) $report['volume']['dine_in']->customers === 9
            && (int) $report['volume']['dine_in']->eligible === 6 && (int) $report['volume']['dine_in']->counted === 3
            && (int) $report['volume']['takeout']->customers === 5
            && (int) $report['spend']['dine_in']->cents === 987654
            && (int) $report['spend']['dine_in']->customers === 6
            && (int) $report['spend']['dine_in']->matched === 2
            && $report['undated'] === 1 && $report['comparison']['dine_in']['percent'] === null
            && (float) $report['comparison']['takeout']['percent'] === 150.0);
});

test('dashboard preparation totals and standard logout are preserved across roles', function (string $role) {
    $this->travelTo(Carbon::parse('2026-11-30 01:00:00', 'UTC'));
    $staff = User::factory()->create(['role' => $role]);
    $owner = $role === 'cashier' ? $staff : User::factory()->create();
    $order = reportOrder($owner, 'DASH');
    reportLine($order, 'Order Item', 2);
    reportEvent($order, 'ready', '2026-11-29 16:05:00');
    $response = $this->actingAs($staff)->get(route($role === 'kitchen_staff' ? 'kitchen.dashboard' : 'dashboard'));
    $response->assertOk()->assertDontSee('Lock / Switch account')->assertDontSee('name="terminal"', false);
    if ($role === 'kitchen_staff') {
        $response->assertViewHas('preparedToday', ['orders' => 1, 'items' => 2])
            ->assertSee('Kitchen workload')->assertSee('Kitchen Display System')->assertDontSee('/kitchen/reports');
        $this->get(route('kitchen.kds'))->assertOk()->assertDontSee('/kitchen/reports');
    } elseif ($role !== 'cashier') {
        $response->assertViewHas('preparedToday', 1)->assertViewHas('customers', 0);
    } else {
        $response->assertViewHas('customers', 0)->assertDontSee('Orders prepared today');
    }
    $this->post(route('logout'))->assertRedirect('/');
    $this->assertGuest();
})->with(['admin', 'manager', 'cashier', 'kitchen_staff']);
