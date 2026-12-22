<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\WarehouseRequest;
use App\Http\Resources\WarehouseResource;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class WarehouseController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return WarehouseResource::collection(Warehouse::withStock()->orderBy('code')->get());
    }

    public function show(Warehouse $warehouse): WarehouseResource
    {
        return new WarehouseResource($this->reload($warehouse));
    }

    public function store(WarehouseRequest $request): JsonResponse
    {
        $warehouse = Warehouse::create($request->warehouseData());

        return (new WarehouseResource($this->reload($warehouse)))->response()->setStatusCode(201);
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse): WarehouseResource
    {
        $data = $request->warehouseData();

        if ($data['code'] !== $warehouse->code && $warehouse->hasMovements()) {
            throw new ConflictException(__('messages.warehouse.code_locked'));
        }

        $warehouse->update($data);

        return new WarehouseResource($this->reload($warehouse));
    }

    public function destroy(Warehouse $warehouse): Response
    {
        if ($warehouse->hasMovements()) {
            throw new ConflictException(__('messages.warehouse.has_movements', ['code' => $warehouse->code]));
        }

        $warehouse->delete();

        return response()->noContent();
    }

    private function reload(Warehouse $warehouse): Warehouse
    {
        return Warehouse::withStock()->findOrFail($warehouse->id);
    }
}
