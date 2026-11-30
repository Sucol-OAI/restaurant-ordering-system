<?php

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;

function unpaidReceiptOrder(User $staff): Order
{
    $category = Category::firstOrCreate(['category_name' => 'Meals']);
    $item = MenuItem::create(['category_id' => $category->id, 'name' => 'Chicken Rice', 'price' => 120, 'is_available' => true]);

    test()->actingAs($staff)->post(route('restaurant.orders.store'), [
        'customer_count' => 1, 'order_type' => 'takeout',
        'customer_name' => 'Receipt Guest',
        'items' => [['menu_item_id' => $item->id, 'quantity' => 2]],
    ])->assertSessionHasNoErrors();

    return $staff->orders()->latest('id')->firstOrFail();
}

test('card payments display on receipts and filter orders and reports', function (string $method, string $label) {
    $staff = User::factory()->create(['role' => 'admin']);
    $order = unpaidReceiptOrder($staff);
    $details = route('restaurant.orders', ['order' => $order->id]);
    $pay = route('restaurant.orders.pay', $order);
    $receipt = route('restaurant.orders.receipt', $order);
    $cardFields = ['card_network' => 'BDO', 'card_last_four' => '0182'];

    $this->get($receipt)->assertNotFound();
    $this->from($details)->post($pay, [
        'payment_method' => $method,
        'amount_received' => 241,
        'reference_number' => 'DEMO-APPROVAL-1',
        ...$cardFields,
    ])->assertSessionHasErrors('payment');
    $this->from($details)->post($pay, [
        'payment_method' => $method,
        'amount_received' => 240,
        ...$cardFields,
    ])->assertSessionHasErrors('payment');

    $this->from($details)->post($pay, [
        'payment_method' => $method,
        'amount_received' => 240,
        'reference_number' => 'DEMO-APPROVAL-1',
        ...$cardFields,
    ])->assertRedirect($details)->assertSessionHasNoErrors()->assertSessionHas('success', 'Payment recorded.');

    $payment = $order->payment()->sole();
    expect($payment->payment_method)->toBe($method)
        ->and($payment->change_amount)->toBe('0.00')
        ->and($payment->card_last_four)->toBe('0182');
    $this->get($details)->assertOk()->assertSee('Print Receipt')->assertSee($label);
    $this->get(route('restaurant.orders', ['method' => $method]))->assertOk()->assertSee($order->order_number);
    $this->get(route('restaurant.reports', ['section' => 'payments', 'method' => $method]))
        ->assertOk()->assertViewHas('paidCount', 1)->assertSee($label);

    $printed = $this->get($receipt)->assertOk()
        ->assertSee('Print Receipt')->assertSee('2 × Chicken Rice')->assertSee('₱120.00 each')
        ->assertSee('₱240.00')->assertSee($order->order_number)->assertSee('DEMO-APPROVAL-1')
        ->assertSee($label)->assertDontSee('Workspace navigation');
    $printed->assertSee('•••• 0182')->assertSee('BDO');

    $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->get($receipt)->assertForbidden();
})->with([
    ['debit_card', 'Debit card'],
    ['credit_card', 'Credit card'],
]);

test('card payments require a network and reject digits beyond the allowed last four', function () {
    $order = unpaidReceiptOrder(User::factory()->create(['role' => 'cashier']));
    $pay = route('restaurant.orders.pay', $order);
    $payment = ['payment_method' => 'credit_card', 'amount_received' => 240, 'reference_number' => 'APPROVED-1'];

    $this->post($pay, $payment)->assertSessionHasErrors('payment');
    $this->post($pay, [...$payment, 'card_network' => 'BPI', 'card_last_four' => '000000'])
        ->assertSessionHasErrors('card_last_four');
    expect($order->payment()->exists())->toBeFalse();
});

test('cash receipt reports the actual amount tendered and change', function () {
    $order = unpaidReceiptOrder(User::factory()->create(['role' => 'cashier']));
    $details = route('restaurant.orders', ['order' => $order->id]);
    $receipt = route('restaurant.orders.receipt', $order);

    $this->from($details)->post(route('restaurant.orders.pay', $order), [
        'payment_method' => 'cash', 'amount_received' => 300,
    ])->assertRedirect($details)->assertSessionHasNoErrors()->assertSessionHas('success', 'Payment recorded.');

    $this->get($details)->assertSee('data-receipt-print-url="'.$receipt.'"', false)
        ->assertDontSee('href="'.$receipt.'"', false);
    $this->get($receipt)->assertOk()
        ->assertSeeInOrder(['Cash', 'Amount received', '₱300.00', 'Change', '₱60.00']);
});
