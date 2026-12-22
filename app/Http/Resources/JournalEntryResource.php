<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\JournalEntry */
class JournalEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->entry_date->toDateString(),
            'description' => $this->description,
            'source' => $this->source_type ? ['type' => $this->source_type, 'id' => $this->source_id] : null,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($line) => [
                'account' => $line->account->code.' '.$line->account->name,
                'debit' => Money::format($line->debit),
                'credit' => Money::format($line->credit),
            ])),
        ];
    }
}
