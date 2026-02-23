<?php

namespace App\Repositories\Interfaces;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface InvoiceRepositoryInterface extends BaseRepositoryInterface
{
    public function allByCompany(int $companyId, array $filters = []): LengthAwarePaginator;
    public function findWithItems(int $invoiceId): ?Invoice;
    public function findWithItemsOrFail(int $invoiceId): Invoice;
    public function getByStatus(int $companyId, string $status): Collection;
    public function getOverdue(int $companyId): Collection;
    public function generateInvoiceNumber(int $companyId): string;
    public function sumByStatus(int $companyId, string $status): float;
}