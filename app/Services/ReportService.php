<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\ProductWarehouse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReportService
{
    // Cache TTL in seconds
    const CACHE_TTL = 3600; // 1 hour

    // ─── Balance Sheet ────────────────────────────────────────────
    // Assets = Liabilities + Equity
    // Cached in Redis keyed by company + date.

    public function getBalanceSheet(int $companyId, string $asOf): array
    {
        $cacheKey = "balance_sheet:{$companyId}:{$asOf}";

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($companyId, $asOf) {
            $accounts = Account::with('accountGroup')
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->get();

            $result = [
                'assets'      => [],
                'liabilities' => [],
                'equity'      => [],
                'as_of'       => $asOf,
            ];

            foreach ($accounts as $account) {
                $balance = $account->getBalanceForPeriod('1900-01-01', $asOf);

                if ($balance == 0) continue;

                $section = match ($account->type) {
                    'asset'     => 'assets',
                    'liability' => 'liabilities',
                    'equity'    => 'equity',
                    default     => null,
                };

                if (!$section) continue;

                $result[$section][] = [
                    'code'    => $account->code,
                    'name'    => $account->name,
                    'balance' => $balance,
                ];
            }

            $result['total_assets']      = collect($result['assets'])->sum('balance');
            $result['total_liabilities'] = collect($result['liabilities'])->sum('balance');
            $result['total_equity']      = collect($result['equity'])->sum('balance');

            return $result;
        });
    }

    // ─── Profit & Loss ────────────────────────────────────────────
    // Revenue - COGS = Gross Profit
    // Gross Profit - Expenses = Net Profit

    public function getProfitAndLoss(int $companyId, string $from, string $to): array
    {
        $cacheKey = "pl:{$companyId}:{$from}:{$to}";

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($companyId, $from, $to) {
            $accounts = Account::where('company_id', $companyId)
                ->whereIn('type', ['revenue', 'expense'])
                ->where('is_active', true)
                ->get();

            $revenue  = [];
            $cogs     = [];
            $expenses = [];

            foreach ($accounts as $account) {
                $balance = $account->getBalanceForPeriod($from, $to);

                if ($balance == 0) continue;

                $row = ['code' => $account->code, 'name' => $account->name, 'balance' => $balance];

                if ($account->type === 'revenue') {
                    $revenue[] = $row;
                } elseif ($account->code === '5000') {
                    $cogs[] = $row; // COGS is a special expense
                } else {
                    $expenses[] = $row;
                }
            }

            $totalRevenue  = collect($revenue)->sum('balance');
            $totalCogs     = collect($cogs)->sum('balance');
            $totalExpenses = collect($expenses)->sum('balance');
            $grossProfit   = $totalRevenue - $totalCogs;
            $netProfit     = $grossProfit - $totalExpenses;

            return [
                'period'         => ['from' => $from, 'to' => $to],
                'revenue'        => $revenue,
                'cogs'           => $cogs,
                'expenses'       => $expenses,
                'total_revenue'  => $totalRevenue,
                'total_cogs'     => $totalCogs,
                'gross_profit'   => $grossProfit,
                'total_expenses' => $totalExpenses,
                'net_profit'     => $netProfit,
            ];
        });
    }

    // ─── Dashboard summary ────────────────────────────────────────
    // Key metrics for the home screen — cached short (5 min).

    public function getDashboardSummary(int $companyId): array
    {
        $cacheKey = "dashboard:{$companyId}";

        return Cache::remember($cacheKey, 300, function () use ($companyId) {
            $today     = now()->toDateString();
            $monthStart = now()->startOfMonth()->toDateString();

            return [
                // Sales
                'total_sales_this_month' => Invoice::where('company_id', $companyId)
                    ->whereIn('status', ['confirmed', 'paid'])
                    ->whereDate('invoice_date', '>=', $monthStart)
                    ->sum('total'),

                'unpaid_invoices_count'  => Invoice::where('company_id', $companyId)
                    ->where('status', 'confirmed')
                    ->count(),

                'unpaid_invoices_amount' => Invoice::where('company_id', $companyId)
                    ->where('status', 'confirmed')
                    ->selectRaw('SUM(total - paid_amount) as total')
                    ->value('total') ?? 0,

                'overdue_invoices_count' => Invoice::where('company_id', $companyId)
                    ->where('status', 'confirmed')
                    ->whereDate('due_date', '<', $today)
                    ->count(),

                // Purchasing
                'pending_po_count'       => PurchaseOrder::where('company_id', $companyId)
                    ->whereIn('status', ['sent', 'partial'])
                    ->count(),

                // Inventory
                'low_stock_count'        => ProductWarehouse::whereHas('product', fn($q) =>
                        $q->where('company_id', $companyId)->where('type', 'goods')
                    )
                    ->whereRaw('qty_on_hand - qty_reserved <= 5') // configurable threshold
                    ->count(),
            ];
        });
    }

    // ─── Invalidate cache when data changes ───────────────────────
    // Called by services after creating journals/invoices/etc.

    public function invalidateDashboard(int $companyId): void
    {
        Cache::forget("dashboard:{$companyId}");
    }

    public function invalidateReports(int $companyId): void
    {
        // Tag-based invalidation would be ideal here with Redis tags,
        // but for simplicity we just clear by known keys for current month.
        Cache::forget("dashboard:{$companyId}");

        $today = now()->toDateString();
        Cache::forget("balance_sheet:{$companyId}:{$today}");
        Cache::forget("pl:{$companyId}:" . now()->startOfMonth()->toDateString() . ":{$today}");
    }
}