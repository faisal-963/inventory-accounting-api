<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StockCountRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\StockCountService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockCountController extends Controller
{
    public function __construct(private readonly StockCountService $counts)
    {
    }

    /** The lines to count: GET /api/stock/count?warehouse=MAIN */
    public function sheet(Request $request): JsonResponse
    {
        $warehouse = Warehouse::where('code', $this->filter($request, 'warehouse'))->firstOrFail();

        return response()->json(['data' => $this->counts->sheet($warehouse)->map(fn (Product $product) => [
            'sku' => $product->sku,
            'name' => $product->name,
            'unit' => $product->unit,
            'expected' => (int) $product->expected,
            'unit_cost' => $product->last_cost === null ? null : Money::format((int) $product->last_cost),
        ])]);
    }

    public function store(StockCountRequest $request): JsonResponse
    {
        $movements = $this->counts->save($request->warehouse(), $request->lines(), $request->validated('reference'), $request->user()->id);

        return StockMovementResource::collection($movements)->response()->setStatusCode(201);
    }
}
