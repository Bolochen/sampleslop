<?php

namespace App\Repositories\Interfaces;

use App\Models\ProductWarehouse;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface StockRepositoryInterface extends BaseRepositoryInterface
{
    // Product warehouse (stock balance) operations
    public function findStock(int $productId, int $warehouseId): ?ProductWarehouse;
    public function findStockOrFail(int $productId, int $warehouseId): ProductWarehouse;
    public function findStockForUpdate(int $productId, int $warehouseId): ProductWarehouse;
    public function upsertStock(int $productId, int $warehouseId): ProductWarehouse;

    // Stock movements (audit log)
    public function createMovement(array $data): StockMovement;
    public function getMovementsByProduct(int $productId, int $warehouseId): LengthAwarePaginator;
    public function getMovementsByReference(string $referenceType, int $referenceId): Collection;
}