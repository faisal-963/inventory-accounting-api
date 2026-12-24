<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\SupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SupplierController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $this->filter($request, 'search');

        $suppliers = $this->withTotals(Supplier::query())
            ->when($search !== null, fn ($q) => $q->where(fn ($q) => $q
                ->where('code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return SupplierResource::collection($suppliers);
    }

    public function show(Supplier $supplier): SupplierResource
    {
        return new SupplierResource($this->reload($supplier));
    }

    public function store(SupplierRequest $request): JsonResponse
    {
        $supplier = Supplier::create($request->validated());

        return (new SupplierResource($this->reload($supplier)))->response()->setStatusCode(201);
    }

    public function update(SupplierRequest $request, Supplier $supplier): SupplierResource
    {
        $supplier->update($request->validated());

        return new SupplierResource($this->reload($supplier));
    }

    public function destroy(Supplier $supplier): Response
    {
        if ($supplier->receipts()->exists()) {
            throw new ConflictException(__('messages.supplier.has_receipts', ['code' => $supplier->code]));
        }

        if ($supplier->purchaseOrders()->exists()) {
            throw new ConflictException(__('messages.supplier.has_orders', ['code' => $supplier->code]));
        }

        $supplier->delete();

        return response()->noContent();
    }

    /** Number of receipts and their total cost (minor units). */
    private function withTotals(Builder $query): Builder
    {
        return $query->withCount('receipts')->withSum('receipts as total_received', 'total_cost');
    }

    private function reload(Supplier $supplier): Supplier
    {
        return $this->withTotals(Supplier::query())->findOrFail($supplier->id);
    }
}
