<?php

namespace App\Repositories\Interfaces;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface ProductRepositoryInterface extends BaseRepositoryInterface
{
    public function allByCompany(int $companyId, array $filters = []): LengthAwarePaginator;
    public function findBySku(int $companyId, string $sku): ?Product;
    public function findWithStock(int $productId, int $warehouseId): ?Product;
    public function searchByName(int $companyId, string $keyword): Collection;
}