<?php

use App\Domain\Orders\OrderCalculator;
use App\Domain\Payments\CashPayment;
use App\Domain\Payments\PaymentOption;
use App\Domain\Payments\ReferencedPayment;

it('calculates order line totals and subtotal', function () {
    $calculator = new OrderCalculator;
    $calculator->addItem(1, 2, 99.00);
    $calculator->addItem(2, 1, 35.00);
    expect($calculator->getSubtotal())->toBe(233.0)
        ->and(count($calculator->getLines()))->toBe(2);
});

it('rejects zero quantity', function () {
    (new OrderCalculator)->addItem(1, 0, 10.00);
})->throws(InvalidArgumentException::class);

it('calculates cash change', function () {
    expect((new CashPayment)->process(150.00, 200.00)['change_amount'])->toBe(50.0);
});

it('rejects insufficient cash', function () {
    (new CashPayment)->process(150.00, 100.00);
})->throws(InvalidArgumentException::class);

it('requires a card approval reference', function () {
    (new ReferencedPayment(PaymentOption::CreditCard))->process(150.00, 150.00, null);
})->throws(InvalidArgumentException::class);
