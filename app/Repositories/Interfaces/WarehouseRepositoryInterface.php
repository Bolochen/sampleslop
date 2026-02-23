<?php

namespace App\Repositories\Interfaces;

use Illuminate\Database\Eloquent\Collection;

interface WarehouseRepositoryInterface extends BaseRepositoryInterface
{
    public function allByCompany(int $companyId, bool $activeOnly = true): Collection;
    public function findByCode(int $companyId, string $code): mixed;
}