<?php

namespace App\Exceptions;

use DateTimeInterface;
use DomainException;
use Illuminate\Http\JsonResponse;

class InsufficientStockException extends DomainException
{
    public function __construct(
        public readonly string $sku,
        public readonly string $warehouseCode,
        public readonly int $requested,
        public readonly int $available,
        /** Set when the stock is there now but had not arrived by this date. */
        public readonly ?DateTimeInterface $date = null,
    ) {
        parent::__construct(__($date ? 'messages.stock.insufficient_on_date' : 'messages.stock.insufficient', [
            'sku' => $sku,
            'warehouse' => $warehouseCode,
            'requested' => $requested,
            'available' => $available,
            'date' => $date?->format('Y-m-d') ?? '',
        ]));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => [$this->date ? 'occurred_at' : 'quantity' => [$this->getMessage()]],
            'available' => $this->available,
        ], 422);
    }
}
