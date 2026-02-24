<?php

namespace App\Http\Controllers;

use App\Repositories\Interfaces\ProductRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(
        protected ProductRepositoryInterface $productRepository
    ) {}

    // GET /api/products
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'category_id', 'type', 'is_active', 'per_page']);

        $products = $this->productRepository->allByCompany($this->companyId(), $filters);

        return $this->success($products);
    }

    // GET /api/products/search?q=keyword
    // Used by invoice/PO forms to quickly find products
    public function search(Request $request): JsonResponse
    {
        $request->validate(['q' => 'required|string|min:1']);

        $products = $this->productRepository->searchByName($this->companyId(), $request->q);

        return $this->success($products);
    }

    // POST /api/products
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'        => 'required|string|max:255',
            'sku'         => 'required|string|max:100|unique:products,sku',
            'barcode'     => 'nullable|string|max:100',
            'category_id' => 'nullable|exists:categories,id',
            'unit_id'     => 'nullable|exists:units,id',
            'type'        => 'required|in:goods,service',
            'cost_price'  => 'required|numeric|min:0',
            'sell_price'  => 'required|numeric|min:0',
            'description' => 'nullable|string',
        ]);

        $product = $this->productRepository->create([
            ...$data,
            'company_id' => $this->companyId(),
        ]);

        return $this->created($product->load(['category', 'unit']));
    }

    // GET /api/products/{id}
    public function show(int $id): JsonResponse
    {
        $product = $this->productRepository->findByIdOrFail($id);

        return $this->success($product->load(['category', 'unit', 'productWarehouses.warehouse']));
    }

    // GET /api/products/{id}/stock
    // Returns stock levels across all warehouses for this product
    public function stock(int $id): JsonResponse
    {
        $product = $this->productRepository->findByIdOrFail($id);

        $stock = $product->productWarehouses()
            ->with('warehouse')
            ->get()
            ->map(fn($pw) => [
                'warehouse_id'   => $pw->warehouse_id,
                'warehouse_name' => $pw->warehouse->name,
                'qty_on_hand'    => $pw->qty_on_hand,
                'qty_reserved'   => $pw->qty_reserved,
                'available_qty'  => $pw->available_qty,
            ]);

        return $this->success($stock);
    }

    // PUT /api/products/{id}
    public function update(Request $request, int $id): JsonResponse
    {
        $product = $this->productRepository->findByIdOrFail($id);

        $data = $request->validate([
            'name'        => 'sometimes|string|max:255',
            'barcode'     => 'nullable|string|max:100',
            'category_id' => 'nullable|exists:categories,id',
            'unit_id'     => 'nullable|exists:units,id',
            'cost_price'  => 'sometimes|numeric|min:0',
            'sell_price'  => 'sometimes|numeric|min:0',
            'description' => 'nullable|string',
            'is_active'   => 'sometimes|boolean',
        ]);

        $product = $this->productRepository->update($product, $data);

        return $this->success($product);
    }
}