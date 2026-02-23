<?php

namespace App\Repositories\Interfaces;

use App\Models\PurchaseOrder;
use Illuminate\Pagination\LengthAwarePaginator;

interface PurchaseOrderRepositoryInterface extends BaseRepositoryInterface
{
    public function allByCompany(int $companyId, array $filters = []): LengthAwarePaginator;
    public function findWithItems(int $purchaseOrderId): ?PurchaseOrder;
    public function findWithItemsOrFail(int $purchaseOrderId): PurchaseOrder;
    public function generatePoNumber(int $companyId): string;
}