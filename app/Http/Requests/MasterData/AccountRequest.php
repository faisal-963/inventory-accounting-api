<?php

namespace App\Http\Requests\MasterData;

use App\Enums\AccountType;
use App\Models\Account;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountRequest extends FormRequest
{
    public function rules(): array
    {
        /** @var Account|null $account the account being edited (null when creating) */
        $account = $this->route('account');

        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z][0-9A-Za-z.-]*$/', Rule::unique('accounts')->ignore($account)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(AccountType::class)],
            'parent_code' => ['nullable', 'string', 'exists:accounts,code', $this->validParent($account)],
        ];
    }

    /** A parent must have the same type and must not be the account itself or one of its descendants. */
    private function validParent(?Account $account): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($account) {
            $parent = Account::where('code', $value)->first();
            if (! $parent) {
                return;
            }

            if ($parent->type->value !== $this->input('type')) {
                $fail(__('messages.account.parent_type'));
            }

            // Walk up from the proposed parent; reaching the account itself would create a cycle.
            for ($node = $parent; $account && $node; $node = $node->parent) {
                if ($node->is($account)) {
                    $fail(__('messages.account.parent_cycle'));

                    return;
                }
            }
        };
    }

    /** Validated data with parent_code resolved to parent_id; an update that omits parent_code keeps the parent. */
    public function accountData(): array
    {
        $data = $this->safe()->only(['code', 'name', 'type']);

        return $this->has('parent_code') ? $data + ['parent_id' => $this->parentId()] : $data;
    }

    private function parentId(): ?int
    {
        $code = $this->validated('parent_code');

        return $code ? Account::where('code', $code)->value('id') : null;
    }
}
