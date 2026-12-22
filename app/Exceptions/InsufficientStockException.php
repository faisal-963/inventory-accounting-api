<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

class InsufficientStockException extends DomainException
{
    public function __construct(
        public readonly string $sku,
        public readonly string $warehouseCode,
        public readonly int $requested,
        public readonly int $available,
    ) {
        parent::__construct(__('messages.stock.insufficient', [
            'sku' => $sku,
            'warehouse' => $warehouseCode,
            'requested' => $requested,
            'available' => $available,
        ]));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => ['quantity' => [$this->getMessage()]],
            'available' => $this->available,
        ], 422);
    }
}
