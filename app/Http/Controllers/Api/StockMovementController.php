<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustStockRequest;
use App\Http\Requests\IssueStockRequest;
use App\Http\Requests\ReceiveStockRequest;
use App\Http\Requests\TransferStockRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\StockMovement;
use App\Services\Inventory\InventoryService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockMovementController extends Controller
{
    public function __construct(private readonly InventoryService $inventory)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $movements = StockMovement::query()
            ->with(['product', 'warehouse', 'toWarehouse', 'supplier'])
            ->when($this->filter($request, 'sku'), fn ($q, $sku) => $q->whereRelation('product', 'sku', $sku))
            ->when($this->filter($request, 'type'), fn ($q, $type) => $q->where('type', $type))
            ->when($this->filter($request, 'supplier'), fn ($q, $code) => $q->whereRelation('supplier', 'code', $code))
            ->latest('occurred_at')->latest('id')
            ->paginate(25)
            ->withQueryString();

        return StockMovementResource::collection($movements);
    }

    public function show(StockMovement $movement): StockMovementResource
    {
        return new StockMovementResource(
            $movement->load(['product', 'warehouse', 'toWarehouse', 'supplier', 'allocations.batch', 'createdBatches', 'journalEntry.lines.account'])
        );
    }

    public function receive(ReceiveStockRequest $request): JsonResponse
    {
        return $this->created($this->inventory->receive(
            $request->product(),
            $request->warehouse(),
            (int) $request->validated('quantity'),
            Money::toMinor($request->validated('unit_cost')),
            $request->validated('reference'),
            $request->occurredAt(),
            $request->user()->id,
            $request->supplier(),
        ));
    }

    public function issue(IssueStockRequest $request): JsonResponse
    {
        return $this->created($this->inventory->issue(
            $request->product(),
            $request->warehouse(),
            (int) $request->validated('quantity'),
            $request->validated('reference'),
            $request->occurredAt(),
            $request->user()->id,
        ));
    }

    public function transfer(TransferStockRequest $request): JsonResponse
    {
        return $this->created($this->inventory->transfer(
            $request->product(),
            $request->warehouse(),
            $request->warehouse('to_warehouse'),
            (int) $request->validated('quantity'),
            $request->validated('reference'),
            $request->occurredAt(),
            $request->user()->id,
        ));
    }

    public function adjust(AdjustStockRequest $request): JsonResponse
    {
        $unitCost = $request->validated('unit_cost');

        return $this->created($this->inventory->adjust(
            $request->product(),
            $request->warehouse(),
            (int) $request->validated('quantity'),
            $unitCost === null ? null : Money::toMinor($unitCost),
            $request->validated('reference'),
            $request->occurredAt(),
            $request->user()->id,
        ));
    }

    private function created(StockMovement $movement): JsonResponse
    {
        return (new StockMovementResource($movement))->response()->setStatusCode(201);
    }
}
