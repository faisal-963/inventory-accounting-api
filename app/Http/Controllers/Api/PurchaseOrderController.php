<?php

namespace App\Http\Controllers\Api;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseOrderRequest;
use App\Http\Resources\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Services\Purchasing\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PurchaseOrderController extends Controller
{
    private const RELATIONS = ['supplier', 'warehouse', 'lines.product'];

    public function __construct(private readonly PurchaseOrderService $orders)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $status = PurchaseOrderStatus::tryFrom($this->filter($request, 'status') ?? '');

        return PurchaseOrderResource::collection(
            PurchaseOrder::with(self::RELATIONS)->when($status, fn ($query) => $query->where('status', $status))
                ->latest('ordered_on')->latest('id')->paginate(25)->withQueryString()
        );
    }

    public function store(PurchaseOrderRequest $request): JsonResponse
    {
        $order = $this->orders->create($request->supplier(), $request->warehouse(), $request->lines(), $request->validated('notes'), $request->user()->id);

        return $this->answer($order)->response()->setStatusCode(201);
    }

    /** The goods arrived: every line becomes a stock receipt. */
    public function receive(Request $request, PurchaseOrder $order): PurchaseOrderResource
    {
        return $this->answer($this->orders->receive($order, $request->user()->id));
    }

    public function cancel(PurchaseOrder $order): PurchaseOrderResource
    {
        return $this->answer($this->orders->cancel($order));
    }

    private function answer(PurchaseOrder $order): PurchaseOrderResource
    {
        return new PurchaseOrderResource($order->load(self::RELATIONS));
    }
}
