<?php

namespace App\Repositories;

use App\Models\Invoice;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class InvoiceRepository extends BaseRepository implements InvoiceRepositoryInterface
{
    public function __construct(Invoice $model)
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
            ->when(isset($filters['warehouse_id']), fn($q) =>
                $q->where('warehouse_id', $filters['warehouse_id'])
            )
            ->when(isset($filters['date_from']), fn($q) =>
                $q->whereDate('invoice_date', '>=', $filters['date_from'])
            )
            ->when(isset($filters['date_to']), fn($q) =>
                $q->whereDate('invoice_date', '<=', $filters['date_to'])
            )
            ->when(isset($filters['search']), fn($q) =>
                $q->where('invoice_number', 'like', "%{$filters['search']}%")
            )
            ->orderByDesc('invoice_date')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function findWithItems(int $invoiceId): ?Invoice
    {
        return $this->model
            ->with(['items.product', 'contact', 'warehouse', 'createdBy', 'payments'])
            ->find($invoiceId);
    }

    public function findWithItemsOrFail(int $invoiceId): Invoice
    {
        return $this->model
            ->with(['items.product', 'contact', 'warehouse', 'createdBy', 'payments'])
            ->findOrFail($invoiceId);
    }

    public function getByStatus(int $companyId, string $status): Collection
    {
        return $this->model
            ->where('company_id', $companyId)
            ->where('status', $status)
            ->with(['contact'])
            ->orderByDesc('invoice_date')
            ->get();
    }

    public function getOverdue(int $companyId): Collection
    {
        return $this->model
            ->where('company_id', $companyId)
            ->whereIn('status', ['confirmed'])
            ->whereDate('due_date', '<', now())
            ->with(['contact'])
            ->orderBy('due_date')
            ->get();
    }

    // Auto-generate next invoice number: INV-2024-0001
    public function generateInvoiceNumber(int $companyId): string
    {
        $year   = now()->format('Y');
        $prefix = "INV-{$year}-";

        $last = $this->model
            ->where('company_id', $companyId)
            ->where('invoice_number', 'like', "{$prefix}%")
            ->orderByDesc('invoice_number')
            ->value('invoice_number');

        $nextNumber = $last
            ? (int) str($last)->afterLast('-')->toString() + 1
            : 1;

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    public function sumByStatus(int $companyId, string $status): float
    {
        return $this->model
            ->where('company_id', $companyId)
            ->where('status', $status)
            ->sum('total');
    }
}