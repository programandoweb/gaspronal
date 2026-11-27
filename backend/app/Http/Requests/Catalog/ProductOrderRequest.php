<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

class ProductOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware requires catalog.manage.
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'list', 'min:1'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }
}
