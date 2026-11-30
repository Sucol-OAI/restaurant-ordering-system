<?php

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;

function recordedReportPayment(User $creator, string $reference, string $paidAt = '2026-11-26 12:30:00', string $value = '10.11', string $orderStatus = 'completed', string $method = 'cash', string $paymentStatus = 'paid'): Payment
{
    $order = Order::create([
        'user_id' => $creator->id, 'order_number' => 'ORD-20261126-'.$reference,
        'order_type' => 'takeout', 'ordered_at' => '2026-11-01 10:00:00',
        'status' => $orderStatus, 'subtotal' => $value, 'total_amount' => $value,
    ]);

    return $order->payment()->create([
        'paid_at' => $paidAt, 'payment_method' => $method,
        'amount_received' => $method === 'cash' ? '20.23' : $value,
        'change_amount' => $method === 'cash' ? '3.02' : 0,
        'status' => $paymentStatus, 'reference_number' => 'private-tender-'.$reference,
    ]);
}

test('recorded payments have at most eight rows and accurate page boundaries for each report role', function (int $count, string $role) {
    $staff = User::factory()->create(['role' => $role, 'status' => 'active']);
    $orders = [];
    for ($i = 1; $i <= $count; $i++) {
        $orders[] = recordedReportPayment($staff, 'BOUND-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT))->order->order_number;
    }
    $orders = array_reverse($orders);
    $scope = ['from' => '2026-11-26', 'section' => 'payments'];
    $this->actingAs($staff);

    foreach (array_chunk($orders, 8) ?: [[]] as $index => $visible) {
        $response = $this->get(route('restaurant.reports', $scope + ['payment_page' => $index + 1]))->assertOk();
        $page = $response->viewData('payments');
        expect($page->total())->toBe($count)
            ->and($page->perPage())->toBe(8)
            ->and($page->currentPage())->toBe($index + 1)
            ->and($page->pluck('order.order_number')->all())->toBe($visible);
        $response->assertDontSee(array_values(array_diff($orders, $visible)));
        if ($count > 8) {
            $response->assertSee('Recorded payments pages')->assertSee('Page '.($index + 1).' of '.$page->lastPage())
                ->assertSeeText($page->firstItem().'–'.$page->lastItem().' of '.$count.' recorded payments');
        } else {
            $response->assertDontSee('Recorded payments pages');
        }
    }
})->with([0, 1, 8, 9, 16, 17])->with(['admin', 'manager']);

test('report pages recover from malformed requests and pages removed by filtering or data changes', function () {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    foreach (range(1, 8) as $i) {
        recordedReportPayment($admin, 'RECOVERY-'.$i);
    }
    $ninth = recordedReportPayment($admin, 'RECOVERY-9', method: 'gcash');
    $url = route('restaurant.reports', ['from' => '2026-11-26', 'section' => 'payments']);
    $this->actingAs($admin);

    foreach (['-1', 'foo', '0', '1.5', '999999999999999999999999'] as $parameter) {
        $response = $this->get($url.'&payment_page='.$parameter)->assertOk()->assertSee($ninth->order->order_number);
        expect($response->viewData('payments')->currentPage())->toBe(1);
    }
    $this->get($url.'&payment_page%5B%5D=2')->assertOk()->assertSee($ninth->order->order_number);
    $this->get($url.'&payment_page='.PHP_INT_MAX)->assertOk()->assertSee('Showing page 1.');
    $this->get($url.'&payment_page=2')->assertOk()->assertSee('Page 2 of 2');
    $this->get($url.'&payment_page=2&method=gcash')->assertOk()->assertSee('Showing page 1.')
        ->assertSee($ninth->order->order_number)->assertDontSee('No payments in this range');

    $ninth->update(['status' => 'refunded']);
    $this->get($url.'&payment_page=2')->assertOk()->assertSee('Showing page 1.')
        ->assertDontSee($ninth->order->order_number)->assertDontSee('No payments in this range');
});

test('payment ordering is stable across pages and the complete authorized print report', function (?string $sort, array $expected) {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $creator = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    foreach (range(1, 9) as $i) {
        recordedReportPayment($creator, 'SORT-'.$i, $i === 1 ? '2026-11-26 08:00:00' : '2026-11-26 08:10:00', $i <= 2 ? '15.12' : '10.11');
    }
    recordedReportPayment($creator, 'OTHER-METHOD', method: 'gcash');
    recordedReportPayment($manager, 'OTHER-CREATOR');
    $scope = ['from' => '2026-11-26', 'to' => '2026-11-26', 'section' => 'payments',
        'staff' => $creator->id, 'status' => 'completed', 'method' => 'cash',
        'chart' => 'line', 'group' => 'week', 'rank' => 'least'];
    if ($sort !== null) {
        $scope['payment_sort'] = $sort;
    }
    $this->actingAs($manager);
    $first = $this->get(route('restaurant.reports', $scope))->assertOk();
    $page = $first->viewData('payments');
    $next = $page->nextPageUrl();
    parse_str(parse_url($next, PHP_URL_QUERY), $params);
    foreach ($scope + ['payment_page' => 2, 'payment_sort' => 'latest'] as $key => $value) {
        expect($params[$key])->toBe((string) $value);
    }
    expect(parse_url($next, PHP_URL_FRAGMENT))->toBe('recorded-payments');
    $second = $this->get($next)->assertOk()->viewData('payments');
    $references = array_map(fn (int $i): string => 'ORD-20261126-SORT-'.$i, $expected);
    expect($page->pluck('order.order_number')->merge($second->pluck('order.order_number'))->all())->toBe($references)
        ->and($this->get($second->previousPageUrl())->assertOk()->viewData('payments')->pluck('id')->all())->toBe($page->pluck('id')->all());

    $print = $this->get(route('restaurant.reports.print', $scope + ['payment_page' => PHP_INT_MAX]))
        ->assertOk()->assertSeeInOrder($references)->assertSee($creator->name)
        ->assertSee(['Gross tender', '₱182.07', '₱27.18'])
        ->assertDontSee(['OTHER-METHOD', 'OTHER-CREATOR', 'Recorded payments pages', 'private-tender-'])
        ->assertDontSee('data-label="Amount received"', false)->assertDontSee('data-label="Cash change"', false);
    expect($print->viewData('payments')->count())->toBe(9);
})->with([
    'newest by default' => [null, [9, 8, 7, 6, 5, 4, 3, 2, 1]],
    'oldest with tied payment timestamps' => ['oldest', [1, 2, 3, 4, 5, 6, 7, 8, 9]],
    'highest value with tied values and timestamps' => ['value', [2, 1, 9, 8, 7, 6, 5, 4, 3]],
]);

test('complete report totals use saved values across each page and include retained cancelled payments', function (string $role) {
    $staff = User::factory()->create(['role' => $role, 'status' => 'active']);
    $firstProduct = MenuItemVariant::factory()->create();
    $secondProduct = MenuItemVariant::factory()->create();
    $name = MenuItem::findOrFail($firstProduct->menu_item_id)->name;
    MenuItem::findOrFail($secondProduct->menu_item_id)->update(['name' => $name]);
    foreach (range(1, 9) as $i) {
        $payment = recordedReportPayment($staff, 'COHORT-'.$i, value: $i === 9 ? '25.11' : '10.11',
            orderStatus: $i === 9 ? 'cancelled' : 'completed', method: $i === 9 ? 'gcash' : 'cash');
        $payment->order->items()->create(['menu_item_id' => $i === 9 ? $secondProduct->menu_item_id : $firstProduct->menu_item_id,
            'unit_price' => 99, 'quantity' => 2, 'subtotal' => '4.13']);
    }
    recordedReportPayment($staff, 'PREVIOUS-DATE', '2026-11-25 15:59:59');
    recordedReportPayment($staff, 'UNPAID', paymentStatus: 'pending');
    $scope = ['from' => '2026-11-26', 'section' => 'payments'];
    $this->actingAs($staff);

    foreach ([route('restaurant.reports', $scope), route('restaurant.reports', $scope + ['payment_page' => 2]), route('restaurant.reports.print', $scope)] as $url) {
        $response = $this->get($url)->assertOk()->assertSee(['₱105.99', '₱11.78', '₱33.04', '₱4.13'])
            ->assertDontSee(['PREVIOUS-DATE', 'UNPAID', 'private-tender-']);
        expect($response->viewData('paidCount'))->toBe(9)
            ->and($response->viewData('statusCounts')->all())->toBe(['completed' => 8, 'cancelled' => 1])
            ->and($response->viewData('parts')->all())->toBe(['cash' => 8, 'gcash' => 1])
            ->and($response->viewData('trend')->sole()['value'])->toBe(105.99)
            ->and($response->viewData('menuMetrics'))->toBe(['quantity' => 18, 'uniqueItems' => 2, 'revenueCents' => 3717])
            ->and($response->viewData('best')->pluck('id')->all())->toBe([$firstProduct->menu_item_id, $secondProduct->menu_item_id]);
        $response->assertSee(['Gross tender', '₱186.95', '₱24.16', '₱80.88']);
        expect($response->viewData('methodTotals')->get('cash'))->toBe(['count' => 8, 'value' => 80.88, 'received' => 161.84, 'change' => 24.16]);
        if ($role === 'manager') {
            $response->assertDontSee('₱20.23')->assertDontSee('data-label="Amount received"', false)->assertDontSee('data-label="Cash change"', false);
            expect(array_intersect(['amount_received', 'change_amount'], array_keys($response->viewData('payments')->first()->getAttributes())))->toBeEmpty();
        }
    }

    $this->get(route('restaurant.reports.print', $scope + ['status' => 'cancelled']))
        ->assertOk()->assertSeeInOrder(['Applied report scope', 'Cancelled', 'Paid orders overview', 'Menu item performance', 'Payment mix', 'Recorded payments', 'ORD-20261126-COHORT-9'])
        ->assertDontSee('ORD-20261126-COHORT-8')
        ->assertViewHas('menuMetrics', ['quantity' => 2, 'uniqueItems' => 1, 'revenueCents' => 413]);

    $this->get(route('restaurant.reports', $scope + ['method' => 'cash']))
        ->assertOk()->assertViewHas('menuMetrics', ['quantity' => 16, 'uniqueItems' => 1, 'revenueCents' => 3304]);

    $this->get(route('restaurant.reports', array_replace($scope, ['section' => 'menu'])))
        ->assertOk()->assertSee(['Item #'.$firstProduct->menu_item_id, 'Item #'.$secondProduct->menu_item_id, '₱37.17']);
})->with(['admin', 'manager']);

test('the print route keeps authentication and role checks and renders an empty complete report safely', function () {
    $url = route('restaurant.reports.print', ['from' => '2026-11-26', 'payment_page' => -1]);
    $this->get($url)->assertRedirect(route('login'));
    $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    $this->actingAs($cashier)->get($url)->assertOk()->assertViewHas('paidCount', 0);
    $this->get(route('restaurant.reports'))->assertOk()->assertViewHas('paidCount', 0);
    $this->get(route('restaurant.logs'))->assertForbidden();

    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $this->actingAs($admin)->get($url)->assertOk()
        ->assertSee(['No paid orders in this range', 'No menu items sold in this range', 'No payments in this range'])
        ->assertDontSee('Recorded payments pages');
});

test('the protected print route validates each applied filter', function (array $query, string $invalidField) {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $this->actingAs($admin)->getJson(route('restaurant.reports.print', $query))->assertUnprocessable()
        ->assertJsonValidationErrors($invalidField);
})->with([
    'date format' => [['from' => '26/11/2026'], 'from'],
    'reversed range' => [['from' => '2026-11-26', 'to' => '2026-11-25'], 'to'],
    'sorting' => [['payment_sort' => 'status'], 'payment_sort'],
    'method' => [['method' => 'card'], 'method'],
    'status' => [['status' => 'unpaid'], 'status'],
    'creator format' => [['staff' => 'bad-id'], 'staff'],
    'creator existence' => [['staff' => 9999], 'staff'],
]);

test('report creator choices preserve historical creators and exclude staff ineligible to create orders', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $manager = User::factory()->create(['role' => 'manager']);
    $cashier = User::factory()->create(['role' => 'cashier']);
    $kitchen = User::factory()->create(['name' => 'Kitchen only', 'role' => User::KITCHEN_ROLE]);
    $inactive = User::factory()->create(['name' => 'Inactive without orders', 'role' => 'cashier', 'status' => 'inactive']);
    $changedRole = User::factory()->create(['name' => 'Former cashier', 'role' => 'cashier']);
    $deactivated = User::factory()->create(['name' => 'Former manager', 'role' => 'manager']);
    $saved = recordedReportPayment($changedRole, 'CREATOR-HISTORY', value: '23.45');
    recordedReportPayment($deactivated, 'OTHER-CREATOR', value: '50.55');
    $changedRole->update(['role' => User::KITCHEN_ROLE]);
    $deactivated->update(['status' => 'inactive']);
    $scope = ['from' => '2026-11-26', 'to' => '2026-11-26', 'section' => 'payments'];

    $report = $this->actingAs($admin)->get(route('restaurant.reports', $scope))
        ->assertSeeText('Former cashier (Kitchen Staff)')
        ->assertSeeText('Former manager (Manager)')
        ->assertDontSeeText($kitchen->name)
        ->assertDontSeeText($inactive->name);
    expect($report->viewData('staff')->modelKeys())->toEqualCanonicalizing([
        $admin->id, $manager->id, $cashier->id, $changedRole->id, $deactivated->id,
    ]);

    foreach (['restaurant.reports', 'restaurant.reports.print'] as $route) {
        $url = route($route, $scope + ['staff' => $changedRole->id]);
        $this->get($url)->assertSeeText($saved->order->order_number)
            ->assertDontSeeText('OTHER-CREATOR')
            ->assertViewHas('orderValue', 23.45);
        $this->getJson(route($route, $scope + ['staff' => $kitchen->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('staff');
    }

    $managerReport = $this->actingAs($manager)->get(route('restaurant.reports', $scope))
        ->assertSeeText('Former cashier (Kitchen Staff)')
        ->assertSeeText('Gross tender');
    expect($managerReport->viewData('staff')->modelKeys())->toEqualCanonicalizing([$changedRole->id, $deactivated->id]);
    $this->get(route('restaurant.reports.print', $scope + ['staff' => $deactivated->id]))
        ->assertSeeText('OTHER-CREATOR')->assertDontSeeText('CREATOR-HISTORY')
        ->assertViewHas('orderValue', 50.55);
    expect($saved->order->fresh()->user_id)->toBe($changedRole->id);
});
