<?php

namespace App\Http\Requests;

use App\Domain\Payments\MonetaryAmount;
use Illuminate\Foundation\Http\FormRequest;

class MenuItemRequest extends FormRequest
{
    public function rules(): array
    {
        $updating = $this->isMethod('PATCH');
        $required = $updating ? ['sometimes', 'required'] : ['required'];

        return [
            'category_id' => [...$required, 'integer', 'exists:categories,id'],
            'name' => [...$required, 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'price' => [...$required, 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.MonetaryAmount::MAX],
            'is_available' => $updating ? ['sometimes', 'required', 'boolean'] : ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'max:2048'],
            'variants_present' => ['sometimes', 'accepted'],
            'variants' => ['sometimes', 'array', 'max:20'],
            'variants.*.label' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'variants.*.price' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.MonetaryAmount::MAX],
        ];
    }
}
