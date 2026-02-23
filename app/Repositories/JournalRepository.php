<?php

namespace App\Repositories;

use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\Account;
use App\Repositories\Interfaces\JournalRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class JournalRepository extends BaseRepository implements JournalRepositoryInterface
{
    public function __construct(Journal $model)
    {
        parent::__construct($model);
    }

    public function allByCompany(int $companyId, array $filters = []): LengthAwarePaginator
    {
        return $this->model
            ->with(['createdBy'])
            ->where('company_id', $companyId)
            ->when(isset($filters['reference_type']), fn($q) =>
                $q->where('reference_type', $filters['reference_type'])
            )
            ->when(isset($filters['date_from']), fn($q) =>
                $q->whereDate('date', '>=', $filters['date_from'])
            )
            ->when(isset($filters['date_to']), fn($q) =>
                $q->whereDate('date', '<=', $filters['date_to'])
            )
            ->when(isset($filters['search']), fn($q) =>
                $q->where('journal_number', 'like', "%{$filters['search']}%")
            )
            ->orderByDesc('date')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function findWithLines(int $journalId): ?Journal
    {
        return $this->model
            ->with(['lines.account', 'createdBy'])
            ->find($journalId);
    }

    public function getByReference(string $referenceType, int $referenceId): Collection
    {
        return $this->model
            ->with(['lines.account'])
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->get();
    }

    // Create journal + all its lines atomically
    // This is the core method called by AccountingService
    public function createWithLines(array $journalData, array $lines): Journal
    {
        $journal = Journal::create($journalData);

        foreach ($lines as $line) {
            JournalLine::create([
                'journal_id'  => $journal->id,
                'account_id'  => $line['account_id'],
                'debit'       => $line['debit'] ?? 0,
                'credit'      => $line['credit'] ?? 0,
                'description' => $line['description'] ?? null,
            ]);
        }

        return $journal->load('lines.account');
    }

    // Auto-generate next journal number: JNL-2024-0001
    public function generateJournalNumber(int $companyId): string
    {
        $year   = now()->format('Y');
        $prefix = "JNL-{$year}-";

        $last = $this->model
            ->where('company_id', $companyId)
            ->where('journal_number', 'like', "{$prefix}%")
            ->orderByDesc('journal_number')
            ->value('journal_number');

        $nextNumber = $last
            ? (int) str($last)->afterLast('-')->toString() + 1
            : 1;

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
}