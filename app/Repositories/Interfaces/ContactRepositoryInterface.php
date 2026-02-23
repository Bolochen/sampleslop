<?php

namespace App\Repositories\Interfaces;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface ContactRepositoryInterface extends BaseRepositoryInterface
{
    public function allByCompany(int $companyId, array $filters = []): LengthAwarePaginator;
    public function getCustomers(int $companyId): Collection;
    public function getSuppliers(int $companyId): Collection;
    public function searchByName(int $companyId, string $keyword): Collection;
}