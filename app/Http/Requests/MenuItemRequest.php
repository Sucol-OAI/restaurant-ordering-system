<?php

namespace App\Http\Requests;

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
            'price' => [...$required, 'numeric', 'min:0.01', 'max:99999999.99'],
            'is_available' => $updating ? ['sometimes', 'required', 'boolean'] : ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'max:2048'],
        ];
    }
}
