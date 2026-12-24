<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ProductRequest;
use App\Http\Resources\ProductResource;
use App\Http\Resources\StockBatchResource;
use App\Http\Resources\StockMovementResource;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\StockCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $this->filter($request, 'search');
        $status = $this->filter($request, 'status');

        $products = Product::query()
            ->withStock()
            ->with('category')
            ->withExists('movements')
            ->when($search !== null, fn ($q) => $q->where(
                fn ($q) => $q->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")
            ))
            ->when($this->filter($request, 'category_id'), fn ($q, $id) => $q->where('category_id', $id))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->boolean('low_stock'), fn ($q) => $q->lowStock())
            ->orderBy('sku')
            ->paginate(25)
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($this->reload($product));
    }

    public function store(ProductRequest $request): JsonResponse
    {
        $product = Product::create($request->productData());

        return (new ProductResource($this->reload($product)))->response()->setStatusCode(201);
    }

    public function update(ProductRequest $request, Product $product): ProductResource
    {
        $data = $request->productData();

        // The SKU identifies the product on existing movements and documents.
        if ($data['sku'] !== $product->sku && $product->movements()->exists()) {
            throw new ConflictException(__('messages.product.sku_locked'));
        }

        $product->update($data);

        return new ProductResource($this->reload($product));
    }

    public function destroy(Product $product): Response
    {
        if ($product->movements()->exists()) {
            throw new ConflictException(__('messages.product.has_movements', ['sku' => $product->sku]));
        }

        $product->delete();

        return response()->noContent();
    }

    /** Open batches of a product in FIFO order: the order they will be consumed in. */
    public function batches(Product $product): AnonymousResourceCollection
    {
        $batches = $product->batches()
            ->with('warehouse')
            ->where('quantity_remaining', '>', 0)
            ->orderBy('warehouse_id')->orderBy('received_at')->orderBy('id')
            ->get();

        return StockBatchResource::collection($batches);
    }

    /** The latest movements of a product with the quantity left after each: ?warehouse=MAIN for one warehouse. */
    public function card(Request $request, Product $product, StockCard $card): JsonResponse
    {
        $code = $this->filter($request, 'warehouse');
        $warehouse = $code ? Warehouse::where('code', $code)->firstOrFail() : null;
        $lines = $card->of($product, $warehouse);

        return response()->json([
            'data' => array_map(fn (array $line) => [
                'movement' => new StockMovementResource($line['movement']),
                'change' => $line['change'],
                'balance' => $line['balance'],
            ], array_slice($lines, 0, 200)),
            'total' => count($lines),
        ]);
    }

    private function reload(Product $product): Product
    {
        return Product::withStock()->with('category')->withExists('movements')->findOrFail($product->id);
    }
}
