<?php

namespace App\Repositories;

use App\Models\Product;
use App\Repositories\Interfaces\ProductRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ProductRepository extends BaseRepository implements ProductRepositoryInterface
{
    public function __construct(Product $model)
    {
        parent::__construct($model);
    }

    public function allByCompany(int $companyId, array $filters = []): LengthAwarePaginator
    {
        return $this->model
            ->with(['category', 'unit'])
            ->where('company_id', $companyId)
            ->when(isset($filters['search']), fn($q) =>
                $q->where(function ($q) use ($filters) {
                    $q->where('name', 'like', "%{$filters['search']}%")
                      ->orWhere('sku', 'like', "%{$filters['search']}%");
                })
            )
            ->when(isset($filters['category_id']), fn($q) =>
                $q->where('category_id', $filters['category_id'])
            )
            ->when(isset($filters['type']), fn($q) =>
                $q->where('type', $filters['type'])
            )
            ->when(isset($filters['is_active']), fn($q) =>
                $q->where('is_active', $filters['is_active'])
            )
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function findBySku(int $companyId, string $sku): ?Product
    {
        return $this->model
            ->where('company_id', $companyId)
            ->where('sku', $sku)
            ->first();
    }

    // Load product with its stock in a specific warehouse
    public function findWithStock(int $productId, int $warehouseId): ?Product
    {
        return $this->model
            ->with(['productWarehouses' => fn($q) =>
                $q->where('warehouse_id', $warehouseId)
            ])
            ->find($productId);
    }

    public function searchByName(int $companyId, string $keyword): Collection
    {
        return $this->model
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->where('name', 'like', "%{$keyword}%")
            ->limit(20)
            ->get(['id', 'name', 'sku', 'sell_price', 'cost_price', 'type']);
    }
}