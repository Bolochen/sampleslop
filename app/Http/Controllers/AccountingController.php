<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountGroup;
use App\Repositories\Interfaces\JournalRepositoryInterface;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    // GET /api/accounting/accounts
    // Returns full Chart of Accounts grouped by account group
    public function index(): JsonResponse
    {
        $groups = AccountGroup::with(['accounts' => fn($q) => $q->orderBy('code')])
            ->where('company_id', $this->companyId())
            ->orderBy('sort_order')
            ->get()
            ->map(fn($group) => [
                'id'       => $group->id,
                'name'     => $group->name,
                'type'     => $group->type,
                'accounts' => $group->accounts->map(fn($account) => [
                    'id'             => $account->id,
                    'code'           => $account->code,
                    'name'           => $account->name,
                    'type'           => $account->type,
                    'normal_balance' => $account->normal_balance,
                    'is_system'      => $account->is_system,
                    'balance'        => $account->balance,
                ]),
            ]);

        return $this->success($groups);
    }

    // POST /api/accounting/accounts
    // Create a custom account (non-system)
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'account_group_id' => 'required|exists:account_groups,id',
            'parent_id'        => 'nullable|exists:accounts,id',
            'code'             => 'required|string|max:20|unique:accounts,code',
            'name'             => 'required|string|max:255',
            'type'             => 'required|in:asset,liability,equity,revenue,expense',
            'description'      => 'nullable|string',
        ]);

        // Derive normal_balance from type automatically
        $data['normal_balance'] = in_array($data['type'], ['asset', 'expense'])
            ? 'debit'
            : 'credit';

        $account = Account::create([
            ...$data,
            'company_id' => $this->companyId(),
            'is_system'  => false,
        ]);

        return $this->created($account);
    }

    // PUT /api/accounting/accounts/{id}
    public function update(Request $request, int $id): JsonResponse
    {
        $account = Account::findOrFail($id);

        if ($account->is_system) {
            return $this->error('System accounts cannot be modified', 403);
        }

        $data = $request->validate([
            'name'        => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'is_active'   => 'sometimes|boolean',
        ]);

        $account->update($data);

        return $this->success($account);
    }

    // DELETE /api/accounting/accounts/{id}
    public function destroy(int $id): JsonResponse
    {
        $account = Account::findOrFail($id);

        if (!$account->isDeletable()) {
            return $this->error(
                $account->is_system
                    ? 'System accounts cannot be deleted'
                    : 'Account has journal entries and cannot be deleted',
                422
            );
        }

        $account->delete();

        return $this->success(null, 'Account deleted');
    }
}


class JournalController extends Controller
{
    public function __construct(
        protected JournalRepositoryInterface $journalRepository,
        protected ReportService              $reportService,
    ) {}

    // GET /api/accounting/journals
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            'reference_type', 'date_from', 'date_to', 'search', 'per_page'
        ]);

        $journals = $this->journalRepository->allByCompany($this->companyId(), $filters);

        return $this->success($journals);
    }

    // GET /api/accounting/journals/{id}
    public function show(int $id): JsonResponse
    {
        $journal = $this->journalRepository->findWithLines($id);

        return $this->success($journal);
    }

    // GET /api/accounting/reports/balance-sheet?as_of=2024-12-31
    public function balanceSheet(Request $request): JsonResponse
    {
        $request->validate(['as_of' => 'required|date']);

        $report = $this->reportService->getBalanceSheet(
            $this->companyId(),
            $request->as_of
        );

        return $this->success($report);
    }

    // GET /api/accounting/reports/profit-loss?from=2024-01-01&to=2024-12-31
    public function profitAndLoss(Request $request): JsonResponse
    {
        $request->validate([
            'from' => 'required|date',
            'to'   => 'required|date|after_or_equal:from',
        ]);

        $report = $this->reportService->getProfitAndLoss(
            $this->companyId(),
            $request->from,
            $request->to
        );

        return $this->success($report);
    }
}