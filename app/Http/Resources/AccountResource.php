<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Account (loaded with debit/credit sums, children_count and parent) */
class AccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $debit = (int) ($this->debit ?? 0);
        $credit = (int) ($this->credit ?? 0);
        $net = $debit - $credit;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type->value,
            'parent_code' => $this->parent?->code,
            'debit' => Money::format($debit),
            'credit' => Money::format($credit),
            'balance' => Money::format($this->type->isDebitNormal() ? $net : -$net),
            'is_system' => $this->isSystemAccount(),
            'has_entries' => (bool) ($this->lines_exists ?? $this->lines()->exists()),
            'children_count' => (int) ($this->children_count ?? 0),
        ];
    }
}
