<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WarehouseRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', Rule::unique('warehouses')->ignore($this->route('warehouse'))],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Validated data. Optional fields left out get their default when creating,
     * and keep their current value when updating.
     */
    public function warehouseData(): array
    {
        $data = $this->validated();

        if (($data['is_active'] ?? null) === null) {
            unset($data['is_active']);
        }

        return $this->route('warehouse') ? $data : $data + ['is_active' => true];
    }
}
