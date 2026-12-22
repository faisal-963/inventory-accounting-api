<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', Rule::unique('products')->ignore($this->route('product'))],
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:20'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'reorder_level' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['sku.regex' => __('messages.product.sku_format')];
    }

    /**
     * Validated data. Optional fields left out get their default when creating,
     * and keep their current value when updating.
     */
    public function productData(): array
    {
        $optional = ['unit' => 'pcs', 'reorder_level' => 0, 'is_active' => true];
        $data = array_filter($this->validated(), fn ($value, $key) => $value !== null || ! isset($optional[$key]), ARRAY_FILTER_USE_BOTH);

        return $this->route('product') ? $data : $data + $optional;
    }
}
