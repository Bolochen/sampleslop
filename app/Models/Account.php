<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    protected $fillable = [
        'company_id',
        'account_group_id',
        'parent_id',
        'code',
        'name',
        'type',
        'normal_balance',
        'is_system',
        'is_active',
        'description',
        'sort_order',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function accountGroup(): BelongsTo
    {
        return $this->belongsTo(AccountGroup::class);
    }

    // Parent account (for nested chart of accounts)
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    // Child accounts
    public function children(): HasMany
    {
        return $this->hasMany(Account::class, 'parent_id');
    }

    public function journalLines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    // Calculate current balance from all posted journal lines
    // Uses normal_balance to determine if the result is positive or negative
    public function getBalanceAttribute(): float
    {
        $totals = $this->journalLines()
            ->whereHas('journal', fn($q) => $q->where('status', 'posted'))
            ->selectRaw('SUM(debit) as total_debit, SUM(credit) as total_credit')
            ->first();

        $totalDebit  = $totals->total_debit ?? 0;
        $totalCredit = $totals->total_credit ?? 0;

        // Normal balance determines which side is "positive"
        return $this->normal_balance === 'debit'
            ? $totalDebit - $totalCredit
            : $totalCredit - $totalDebit;
    }

    // Balance for a given date range — used in reports
    public function getBalanceForPeriod(string $from, string $to): float
    {
        $totals = $this->journalLines()
            ->whereHas('journal', fn($q) => $q
                ->where('status', 'posted')
                ->whereBetween('date', [$from, $to])
            )
            ->selectRaw('SUM(debit) as total_debit, SUM(credit) as total_credit')
            ->first();

        $totalDebit  = $totals->total_debit ?? 0;
        $totalCredit = $totals->total_credit ?? 0;

        return $this->normal_balance === 'debit'
            ? $totalDebit - $totalCredit
            : $totalCredit - $totalDebit;
    }

    public function isDeletable(): bool
    {
        return !$this->is_system && $this->journalLines()->doesntExist();
    }
}
