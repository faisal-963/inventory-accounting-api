<?php

namespace App\Http\Requests;

class IssueStockRequest extends StockRequest
{
    public function rules(): array
    {
        return $this->commonRules() + [
            'quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}
