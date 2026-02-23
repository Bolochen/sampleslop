<?php

namespace App\Repositories;

use App\Models\ProductWarehouse;
use App\Models\StockMovement;
use App\Repositories\Interfaces\StockRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class StockRepository extends BaseRepository implements StockRepositoryInterface
{
    public function __construct(ProductWarehouse $model)
    {
        parent::__construct($model);
    }

    public function findStock(int $productId, int $warehouseId): ?ProductWarehouse
    {
        return ProductWarehouse::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();
    }

    public function findStockOrFail(int $productId, int $warehouseId): ProductWarehouse
    {
        return ProductWarehouse::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->firstOrFail();
    }

    // lockForUpdate prevents race conditions when multiple requests
    // try to reduce the same product stock at the same time
    public function findStockForUpdate(int $productId, int $warehouseId): ProductWarehouse
    {
        return ProductWarehouse::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    // Get or create stock record for a product in a warehouse
    // Used when receiving a purchase — product may not exist in warehouse yet
    public function upsertStock(int $productId, int $warehouseId): ProductWarehouse
    {
        return ProductWarehouse::firstOrCreate(
            ['product_id' => $productId, 'warehouse_id' => $warehouseId],
            ['qty_on_hand' => 0, 'qty_reserved' => 0]
        );
    }

    public function createMovement(array $data): StockMovement
    {
        return StockMovement::create($data);
    }

    public function getMovementsByProduct(int $productId, int $warehouseId): LengthAwarePaginator
    {
        return StockMovement::with(['createdBy', 'warehouse'])
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->orderByDesc('created_at')
            ->paginate(20);
    }

    public function getMovementsByReference(string $referenceType, int $referenceId): Collection
    {
        return StockMovement::where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->with(['product', 'warehouse'])
            ->get();
    }
}