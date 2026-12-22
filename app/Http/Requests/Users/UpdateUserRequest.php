<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function rules(): array
    {
        $isSelf = $this->route('user')->is($this->user());

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'password' => ['sometimes', 'string', Password::min(8)->letters()->numbers()],
            // Admins cannot lock themselves out by deactivating their own account or dropping their admin role.
            'is_active' => ['sometimes', 'boolean', Rule::when($isSelf, ['accepted'])],
            'roles' => ['sometimes', 'array', 'min:1', Rule::when($isSelf, [fn ($attr, $value, $fail) => in_array('admin', (array) $value, true) ?: $fail(__('messages.user.own_admin_role'))])],
            'roles.*' => ['string', 'distinct', 'exists:roles,name'],
        ];
    }

    public function messages(): array
    {
        return ['is_active.accepted' => __('messages.user.own_deactivation')];
    }
}
