<?php

namespace App\Repositories;

use App\Models\Warehouse;
use App\Repositories\Interfaces\WarehouseRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class WarehouseRepository extends BaseRepository implements WarehouseRepositoryInterface
{
    public function __construct(Warehouse $model)
    {
        parent::__construct($model);
    }

    public function allByCompany(int $companyId, bool $activeOnly = true): Collection
    {
        return $this->model
            ->where('company_id', $companyId)
            ->when($activeOnly, fn($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get();
    }

    public function findByCode(int $companyId, string $code): mixed
    {
        return $this->model
            ->where('company_id', $companyId)
            ->where('code', $code)
            ->first();
    }
}