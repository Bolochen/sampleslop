<?php

namespace App\Repositories;

use App\Models\Contact;
use App\Repositories\Interfaces\ContactRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ContactRepository extends BaseRepository implements ContactRepositoryInterface
{
    public function __construct(Contact $model)
    {
        parent::__construct($model);
    }

    public function allByCompany(int $companyId, array $filters = []): LengthAwarePaginator
    {
        return $this->model
            ->where('company_id', $companyId)
            ->when(isset($filters['search']), fn($q) =>
                $q->where(function ($q) use ($filters) {
                    $q->where('name', 'like', "%{$filters['search']}%")
                      ->orWhere('email', 'like', "%{$filters['search']}%")
                      ->orWhere('phone', 'like', "%{$filters['search']}%");
                })
            )
            ->when(isset($filters['type']), fn($q) =>
                $q->where(function ($q) use ($filters) {
                    // 'both' type contacts show up in supplier AND customer filters
                    $q->where('type', $filters['type'])
                      ->orWhere('type', 'both');
                })
            )
            ->when(isset($filters['is_active']), fn($q) =>
                $q->where('is_active', $filters['is_active'])
            )
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function getCustomers(int $companyId): Collection
    {
        return $this->model
            ->where('company_id', $companyId)
            ->whereIn('type', ['customer', 'both'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'type']);
    }

    public function getSuppliers(int $companyId): Collection
    {
        return $this->model
            ->where('company_id', $companyId)
            ->whereIn('type', ['supplier', 'both'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'type']);
    }

    public function searchByName(int $companyId, string $keyword): Collection
    {
        return $this->model
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->where('name', 'like', "%{$keyword}%")
            ->limit(20)
            ->get(['id', 'name', 'type', 'phone']);
    }
}