<?php

namespace App\Http\Requests;

use App\Domain\Orders\OrderCalculator;
use App\Domain\Payments\MonetaryAmount;
use App\Domain\Payments\PaymentOption;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateOrderRequest extends FormRequest
{
    public function rules(): array
    {
        $method = $this->input('payment_method');
        $option = is_string($method) ? PaymentOption::tryFrom($method) : null;
        $banks = $option?->banks() ?? [];
        $usesLocalQr = $option?->usesLocalQr() ?? false;

        return [
            'submission_key' => ['nullable', 'uuid'],
            'customer_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'order_type' => ['required', Rule::in(['dine_in', 'takeout'])],
            'table_selection' => ['exclude_unless:order_type,dine_in', 'required', 'string', 'max:64', 'regex:/\A[1-9][0-9]*:(available|occupied):[0-9]+\z/'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['nullable', 'integer', 'exists:menu_items,id'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:'.OrderCalculator::MAX_QUANTITY],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.instructions' => ['nullable', 'string', 'max:250'],
            'payment_method' => ['nullable', Rule::in(PaymentOption::checkoutCases())],
            'amount_received' => [Rule::excludeIf($usesLocalQr), 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.MonetaryAmount::MAX],
            'reference_number' => [Rule::excludeIf($usesLocalQr), 'nullable', 'string', 'max:100'],
            'card_network' => ['nullable', Rule::in($banks)],
            'card_last_four' => ['nullable', 'string', 'regex:/\A[0-9]{4}\z/'],
        ];
    }
}
