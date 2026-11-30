<?php

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Str;

function recordTrendPayment(User $creator, string $date, string $value, string $method = 'cash', string $status = 'completed'): void
{
    $order = Order::create([
        'user_id' => $creator->id, 'order_number' => 'ORD-TREND-'.Str::ulid(),
        'order_type' => 'takeout', 'ordered_at' => '2016-12-01 09:00:00',
        'status' => $status, 'subtotal' => $value, 'total_amount' => $value,
    ]);
    $order->payment()->create([
        'paid_at' => $date.' 12:00:00', 'payment_method' => $method,
        'amount_received' => $value, 'change_amount' => 0, 'status' => 'paid',
    ]);
}

test('daily chart explains the 423-day jump and subsequent omitted intervals under the applied filters', function (string $role) {
    $staff = User::factory()->create(['role' => $role, 'status' => 'active']);
    recordTrendPayment($staff, '2026-05-30', '51.20', status: 'cancelled');
    recordTrendPayment($staff, '2026-06-01', '14.81');
    recordTrendPayment($staff, '2026-06-02', '15.02');
    recordTrendPayment($staff, '2025-08-10', '99.99', method: 'gcash');
    $scope = ['from' => '2025-01-01', 'to' => '2026-06-04', 'chart' => 'line', 'method' => 'cash'];
    $this->actingAs($staff);

    $response = $this->get(route('restaurant.reports', $scope))->assertOk();
    $points = $response->viewData('trend');
    $gaps = [
        92 => ['count' => 422, 'from' => '2025-04-03', 'to' => '2026-05-29'],
        93 => ['count' => 1, 'from' => '2026-05-31', 'to' => '2026-05-31'],
        95 => ['count' => 2, 'from' => '2026-06-03', 'to' => '2026-06-04'],
    ];
    expect($points)->toHaveCount(95);
    expect($points->slice(91)->pluck('label')->all())->toBe(['2 Apr 2025', '30 May 2026', '1 Jun 2026', '2 Jun 2026']);
    expect($response->viewData('trendGaps'))->toBe($gaps);
    expect($points->sum('value'))->toBe(81.03)
        ->and($response->viewData('orderValue'))->toBe(81.03)
        ->and($response->viewData('paidCount'))->toBe(3);
    $response->assertSee(['Long periods without matching paid orders are shortened in this chart.', '422 days without matching paid orders, 3 Apr 2025 to 29 May 2026.', '1 day without matching paid orders, 31 May 2026.', '2 days without matching paid orders, 3 Jun 2026 to 4 Jun 2026.'])
        ->assertSee('<tr class="report-chart-gap-row" data-chart-gap-row><td colspan="2">', false)
        ->assertSee('data-view-first-gap', false)
        ->assertSee('Gap before this period. 422 days without matching paid orders')
        ->assertDontSee('10 Aug 2025');
    preg_match_all('/<polyline points="([^"]+)"/', $response->getContent(), $segments);
    expect(array_map(fn (string $segment): int => count(explode(' ', $segment)), $segments[1]))->toBe([92, 2]);

    $print = $this->get(route('restaurant.reports.print', $scope + ['payment_page' => 99]))->assertOk()
        ->assertSee(['Grouped by day', '422 days without matching paid orders', '2 days without matching paid orders', '₱81.03', 'Recorded payments'])->assertDontSee('View period without sales');
    expect($print->viewData('payments'))->toHaveCount(3);
    expect($print->viewData('trendGaps'))->toBe($gaps);
})->with(['admin', 'manager']);

test('weekly report keeps Monday boundaries and the applied dates of partial weeks across years', function () {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    recordTrendPayment($admin, '2023-12-31', '10.15');
    recordTrendPayment($admin, '2024-01-01', '20.50');
    recordTrendPayment($admin, '2025-10-09', '1.35');
    recordTrendPayment($admin, '2025-10-10', '100.00');

    $response = $this->actingAs($admin)->get(route('restaurant.reports', [
        'from' => '2023-12-29', 'to' => '2025-10-09', 'group' => 'week', 'chart' => 'columns',
    ]))->assertOk();
    $points = $response->viewData('trend');
    expect($points->first())->toBe(['label' => 'Week of 25 Dec 2023', 'value' => 10.15,
        'partial' => ['from' => '2023-12-29', 'to' => '2023-12-31']]);
    expect($points[1])->toBe(['label' => 'Week of 1 Jan 2024', 'value' => 20.50, 'partial' => null]);
    expect($points->last())->toBe(['label' => 'Week of 6 Oct 2025', 'value' => 1.35,
        'partial' => ['from' => '2025-10-06', 'to' => '2025-10-09']]);
    expect($response->viewData('trendGaps'))->toBe([92 => ['count' => 1, 'from' => '2025-09-29', 'to' => '2025-10-05']]);
    expect($response->viewData('paidCount'))->toBe(3);
    expect($points->sum('value'))->toEqual(32.00);
    $response->assertSee(['Selected dates in this period are 29 Dec 2023 to 31 Dec 2023.', '1 week without matching paid orders, 29 Sep 2025 to 5 Oct 2025.']);
});

test('monthly report counts calendar months and keeps leap day and partial coverage', function () {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    recordTrendPayment($manager, '2016-12-31', '9.21');
    recordTrendPayment($manager, '2017-01-01', '10.00');
    recordTrendPayment($manager, '2028-02-29', '21.68');
    recordTrendPayment($manager, '2028-03-03', '4.11');
    $other = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
    recordTrendPayment($other, '2027-02-05', '99.00');

    $response = $this->actingAs($manager)->get(route('restaurant.reports', [
        'from' => '2016-12-29', 'to' => '2028-03-04', 'group' => 'month', 'staff' => $manager->id,
    ]))->assertOk();
    $points = $response->viewData('trend');
    expect($points->first())->toBe(['label' => 'Dec 2016', 'value' => 9.21, 'partial' => ['from' => '2016-12-29', 'to' => '2016-12-31']]);
    expect($points[1]['label'])->toBe('Jan 2017');
    expect($points[92])->toBe(['label' => 'Feb 2028', 'value' => 21.68, 'partial' => null]);
    expect($points->last())->toBe(['label' => 'Mar 2028', 'value' => 4.11, 'partial' => ['from' => '2028-03-01', 'to' => '2028-03-04']]);
    expect($response->viewData('trendGaps'))->toBe([92 => ['count' => 42, 'from' => '2024-08-01', 'to' => '2028-01-31']]);
    expect($points->sum('value'))->toEqual(45.00);
    $response->assertSee(['42 months without matching paid orders, 1 Aug 2024 to 31 Jan 2028.', 'Selected dates in this period are 1 Mar 2028 to 4 Mar 2028.']);
});

test('consecutive leap-day, empty and single-point reports keep their paid dates and exact values', function () {
    $staff = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    recordTrendPayment($staff, '2024-02-28', '4.02');
    recordTrendPayment($staff, '2024-03-02', '1.23');
    $this->actingAs($staff);

    $response = $this->get(route('restaurant.reports', ['from' => '2024-02-28', 'to' => '2024-03-02', 'chart' => 'line']))
        ->assertOk()->assertDontSee('data-chart-gap-row', false);
    expect($response->viewData('trend')->pluck('value', 'label')->all())->toEqual([
        '28 Feb 2024' => 4.02, '29 Feb 2024' => 0, '1 Mar 2024' => 0, '2 Mar 2024' => 1.23,
    ]);
    expect($response->viewData('trendGaps'))->toBe([]);

    $this->get(route('restaurant.reports', ['from' => '2024-02-28', 'group' => 'month']))
        ->assertOk()->assertSee(['Feb 2024', 'Selected dates in this period are 28 Feb 2024.', '₱4.02', 'View chart data'])
        ->assertDontSee('View period without sales');
    $this->get(route('restaurant.reports', ['from' => '2024-02-29']))
        ->assertOk()->assertSee('No paid orders in this range')->assertDontSee('View period without sales');
});

test('an isolated sales point renders on the real chart in either chart mode', function (string $group, string $mode, string $label) {
    $staff = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    recordTrendPayment($staff, '2024-02-29', '4.02');

    $response = $this->actingAs($staff)->get(route('restaurant.reports', [
        'from' => '2024-02-29', 'to' => '2024-02-29', 'group' => $group, 'chart' => $mode,
    ]));

    $response->assertOk()->assertSee(['Chart view', 'Line trend', 'Bar chart', 'View chart data', '₱4.02'])
        ->assertSee('data-series="'.$mode.'"', false)
        ->assertSee('data-chart-date="'.$label.'"', false)
        ->assertDontSee('data-view-first-gap', false);
    expect($response->viewData('trend')->sole()['value'])->toBe(4.02)
        ->and(substr_count($response->getContent(), 'data-chart-date='))->toBe(1)
        ->and(substr_count($response->getContent(), 'datetime="2024-02-29"'))->toBe(1);
})->with([
    'daily line' => ['day', 'line', '29 Feb 2024'],
    'daily bar' => ['day', 'columns', '29 Feb 2024'],
    'weekly bar' => ['week', 'columns', 'Week of 26 Feb 2024'],
    'monthly line' => ['month', 'line', 'Feb 2024'],
]);

test('reports expose an applied print destination without preloading the complete document', function () {
    $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    foreach (range(1, 9) as $index) {
        recordTrendPayment($manager, '2024-02-29', (string) $index);
    }
    $filters = ['from' => '2024-02-29', 'method' => 'cash', 'payment_sort' => 'value', 'section' => 'payments'];

    $screen = $this->actingAs($manager)->get(route('restaurant.reports', $filters + ['payment_page' => 2]))
        ->assertOk()->assertSee('data-report-print-link', false)->assertSee('role="status"', false)
        ->assertDontSee(['report-print-frame', 'opens in a new tab']);
    $url = route('restaurant.reports.print', [
        'preset' => 'custom', 'from' => '2024-02-29', 'to' => '2024-02-29',
        'method' => 'cash', 'section' => 'payments', 'payment_sort' => 'value', 'group' => 'day', 'chart' => 'columns', 'rank' => 'popular',
    ]);
    $screen->assertSee('href="'.e($url).'"', false);
    expect($screen->viewData('payments')->count())->toBe(1);

    $print = $this->get($url)->assertOk()->assertSee('data-report-print', false)
        ->assertSee('Gross tender')->assertDontSee('data-report-print-link')
        ->assertDontSee('data-label="Amount received"', false)->assertDontSee('data-label="Cash change"', false);
    expect($print->viewData('payments')->pluck('order.total_amount')->all())->toBe(['9.00', '8.00', '7.00', '6.00', '5.00', '4.00', '3.00', '2.00', '1.00']);
});
