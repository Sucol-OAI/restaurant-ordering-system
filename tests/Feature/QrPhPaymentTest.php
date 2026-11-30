<?php

use App\Domain\Payments\PaymentOption;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\QrPhCheckout;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

function newOrderForQrPhTest(): Order
{
    $staff = User::factory()->create(['role' => 'admin']);
    $category = Category::create(['category_name' => 'Meals']);
    $item = MenuItem::create(['category_id' => $category->id, 'name' => 'Chicken Rice', 'price' => 99.50, 'is_available' => true]);

    test()->actingAs($staff)->post(route('restaurant.orders.store'), [
        'customer_count' => 1, 'order_type' => 'takeout',
        'items' => [['menu_item_id' => $item->id, 'quantity' => 2]],
    ])->assertSessionHasNoErrors();

    return $staff->orders()->sole();
}

test('a local QR payment requires staff verification and records the saved total without a reference', function (string $method, string $label) {
    Http::preventStrayRequests();
    $order = newOrderForQrPhTest();
    $endpoint = route('restaurant.orders.pay', $order);
    $receipt = route('restaurant.orders.receipt', $order);
    $destination = route('restaurant.orders', ['order' => $order->id]);
    $this->get($receipt)->assertNotFound();
    $this->get(route('restaurant.orders', ['order' => $order->id, 'action' => 'pay']))
        ->assertOk()->assertSee('order-qr-code.js')->assertSee('verified that the full amount was received')
        ->assertSee('data-order-id="'.$order->id.'"', false)->assertSee('199.00');

    // Metadata and requests from the QR do not authorize a payment.
    $this->postJson($endpoint, ['payment_method' => $method, 'amount_received' => 199])
        ->assertUnprocessable()->assertJsonValidationErrors('qr_receipt_confirmed');
    expect($order->payment()->exists())->toBeFalse();

    $this->postJson($endpoint, [
        'payment_method' => $method,
        'qr_receipt_confirmed' => '1',
        'amount_received' => '9.99',
        'reference_number' => ['discarded'],
    ])->assertOk()->assertExactJson(['receipt' => $receipt, 'order' => $destination])
        ->assertSessionHas('success', 'Payment recorded.');

    $payment = $order->payment()->sole();
    expect($payment->payment_method)->toBe($method)
        ->and($payment->amount_received)->toBe('199.00')
        ->and($payment->change_amount)->toBe('0.00')
        ->and($payment->reference_number)->toBeNull();
    $this->get($destination)->assertSee('Payment recorded.')->assertSee('Print Receipt');
    $this->get($receipt)->assertOk()->assertSee($label)->assertSee('₱199.00')->assertSee('Paid');
    $this->get(route('restaurant.reports', ['section' => 'payments', 'method' => $method]))
        ->assertOk()->assertViewHas('paidCount', 1);
    $this->postJson($endpoint, ['payment_method' => $method, 'qr_receipt_confirmed' => '1'])
        ->assertUnprocessable()->assertJsonPath('message', 'This order already has a payment record.');
    $this->assertDatabaseCount('payments', 1);
    Http::assertNothingSent();
})->with([
    ['gcash', 'GCash'], ['maya', 'Maya'], ['shopeepay', 'ShopeePay'],
    ['grabpay', 'GrabPay'], ['gotyme', 'GoTyme'], ['seabank', 'SeaBank'],
    ['bdo_pay', 'BDO Pay'], ['bpi_vybe', 'BPI Vybe'], ['unionbank', 'UnionBank'],
]);

test('a form payment with a local wallet returns to the paid order with confirmation', function () {
    $order = newOrderForQrPhTest();
    $destination = route('restaurant.orders', ['order' => $order->id]);

    $this->post(route('restaurant.orders.pay', $order), ['payment_method' => 'maya', 'qr_receipt_confirmed' => '1'])
        ->assertRedirect($destination)->assertSessionHasNoErrors()->assertSessionHas('success', 'Payment recorded.');

    expect($order->payment()->sole()->payment_method)->toBe('maya');
    $this->get($destination)->assertSee('Payment recorded.')->assertSee('Print Receipt');
});

test('the payment menus keep the exact card and digital provider lists', function () {
    expect(PaymentOption::DebitCard->banks())
        ->toBe(['BDO', 'BPI', 'Metrobank', 'Landbank', 'UnionBank', 'Security Bank', 'RCBC', 'Chinabank', 'PNB'])
        ->and(PaymentOption::CreditCard->banks())
        ->toBe(['BDO', 'BPI', 'Metrobank', 'UnionBank', 'RCBC', 'Security Bank', 'EastWest', 'PNB', 'HSBC'])
        ->and(array_map(fn (PaymentOption $provider) => $provider->label(), PaymentOption::groups()['Digital / E-Wallets']))
        ->toBe(['GCash', 'Maya', 'ShopeePay', 'GrabPay', 'GoTyme', 'SeaBank', 'BDO Pay', 'BPI Vybe', 'UnionBank']);
});

test('an unreconciled legacy checkout cannot collect a second payment', function () {
    $order = newOrderForQrPhTest();
    QrPhCheckout::create([
        'order_id' => $order->id, 'attempt_key' => (string) Str::uuid(), 'intent_id' => 'pi_LegacyCheckout', 'amount_cents' => 19900,
    ]);
    $this->postJson(route('restaurant.orders.pay', $order), [
        'payment_method' => 'gcash', 'qr_receipt_confirmed' => '1',
    ])->assertUnprocessable()->assertJsonPath('message', 'An older QR checkout is still open. Ask an administrator to reconcile it before recording another payment.');
    expect($order->payment()->exists())->toBeFalse();
});
