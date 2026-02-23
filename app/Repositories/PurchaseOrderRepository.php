<?php

namespace App\Repositories;

use App\Models\PurchaseOrder;
use App\Repositories\Interfaces\PurchaseOrderRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class PurchaseOrderRepository extends BaseRepository implements PurchaseOrderRepositoryInterface
{
    public function __construct(PurchaseOrder $model)
    {
        parent::__construct($model);
    }

    public function allByCompany(int $companyId, array $filters = []): LengthAwarePaginator
    {
        return $this->model
            ->with(['contact', 'warehouse', 'createdBy'])
            ->where('company_id', $companyId)
            ->when(isset($filters['status']), fn($q) =>
                $q->where('status', $filters['status'])
            )
            ->when(isset($filters['contact_id']), fn($q) =>
                $q->where('contact_id', $filters['contact_id'])
            )
            ->when(isset($filters['date_from']), fn($q) =>
                $q->whereDate('order_date', '>=', $filters['date_from'])
            )
            ->when(isset($filters['date_to']), fn($q) =>
                $q->whereDate('order_date', '<=', $filters['date_to'])
            )
            ->when(isset($filters['search']), fn($q) =>
                $q->where('po_number', 'like', "%{$filters['search']}%")
            )
            ->orderByDesc('order_date')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function findWithItems(int $purchaseOrderId): ?PurchaseOrder
    {
        return $this->model
            ->with(['items.product', 'contact', 'warehouse', 'createdBy', 'receipts', 'payments'])
            ->find($purchaseOrderId);
    }

    public function findWithItemsOrFail(int $purchaseOrderId): PurchaseOrder
    {
        return $this->model
            ->with(['items.product', 'contact', 'warehouse', 'createdBy', 'receipts', 'payments'])
            ->findOrFail($purchaseOrderId);
    }

    // Auto-generate next PO number: PO-2024-0001
    public function generatePoNumber(int $companyId): string
    {
        $year   = now()->format('Y');
        $prefix = "PO-{$year}-";

        $last = $this->model
            ->where('company_id', $companyId)
            ->where('po_number', 'like', "{$prefix}%")
            ->orderByDesc('po_number')
            ->value('po_number');

        $nextNumber = $last
            ? (int) str($last)->afterLast('-')->toString() + 1
            : 1;

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
}