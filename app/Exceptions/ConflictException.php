<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;

/**
 * A request that is valid on its own but would break existing records,
 * e.g. deleting a product that has stock movements. Rendered as 409 Conflict.
 */
class ConflictException extends DomainException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
