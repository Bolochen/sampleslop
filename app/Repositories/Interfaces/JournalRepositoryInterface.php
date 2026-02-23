<?php

namespace App\Repositories\Interfaces;

use App\Models\Journal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface JournalRepositoryInterface extends BaseRepositoryInterface
{
    public function allByCompany(int $companyId, array $filters = []): LengthAwarePaginator;
    public function findWithLines(int $journalId): ?Journal;
    public function getByReference(string $referenceType, int $referenceId): Collection;
    public function createWithLines(array $journalData, array $lines): Journal;
    public function generateJournalNumber(int $companyId): string;
}