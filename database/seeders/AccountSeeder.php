<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\Company;
use Illuminate\Database\Seeder;

class AccountSeeder extends Seeder
{
    /**
     * Seeds the default Chart of Accounts for a given company.
     * Called when a new company is created.
     */
    public function run(Company $company): void
    {
        $groups = [
            [
                'type'       => 'asset',
                'name'       => 'Assets',
                'sort_order' => 1,
                'accounts'   => [
                    ['code' => '1000', 'name' => 'Cash',                    'is_system' => true],
                    ['code' => '1100', 'name' => 'Bank',                    'is_system' => true],
                    ['code' => '1200', 'name' => 'Accounts Receivable',     'is_system' => true],
                    ['code' => '1300', 'name' => 'Inventory',               'is_system' => true],
                    ['code' => '1400', 'name' => 'Prepaid Expenses',        'is_system' => false],
                    ['code' => '1500', 'name' => 'Fixed Assets',            'is_system' => false],
                ],
            ],
            [
                'type'       => 'liability',
                'name'       => 'Liabilities',
                'sort_order' => 2,
                'accounts'   => [
                    ['code' => '2000', 'name' => 'Accounts Payable',        'is_system' => true],
                    ['code' => '2100', 'name' => 'Tax Payable',             'is_system' => false],
                    ['code' => '2200', 'name' => 'Short Term Loans',        'is_system' => false],
                    ['code' => '2300', 'name' => 'Long Term Loans',         'is_system' => false],
                ],
            ],
            [
                'type'       => 'equity',
                'name'       => 'Equity',
                'sort_order' => 3,
                'accounts'   => [
                    ['code' => '3000', 'name' => 'Owner Equity',            'is_system' => false],
                    ['code' => '3100', 'name' => 'Retained Earnings',       'is_system' => false],
                ],
            ],
            [
                'type'       => 'revenue',
                'name'       => 'Revenue',
                'sort_order' => 4,
                'accounts'   => [
                    ['code' => '4000', 'name' => 'Sales Revenue',           'is_system' => true],
                    ['code' => '4100', 'name' => 'Other Income',            'is_system' => false],
                ],
            ],
            [
                'type'       => 'expense',
                'name'       => 'Expenses',
                'sort_order' => 5,
                'accounts'   => [
                    ['code' => '5000', 'name' => 'Cost of Goods Sold',      'is_system' => true],
                    ['code' => '6000', 'name' => 'Operating Expenses',      'is_system' => false],
                    ['code' => '6100', 'name' => 'Salaries & Wages',        'is_system' => false],
                    ['code' => '6200', 'name' => 'Rent Expense',            'is_system' => false],
                    ['code' => '6300', 'name' => 'Utilities',               'is_system' => false],
                    ['code' => '6400', 'name' => 'Depreciation',            'is_system' => false],
                    ['code' => '6900', 'name' => 'Other Expenses',          'is_system' => false],
                ],
            ],
        ];

        // asset and expense accounts increase on the debit side
        // liability, equity, revenue accounts increase on the credit side
        $normalBalanceMap = [
            'asset'     => 'debit',
            'expense'   => 'debit',
            'liability' => 'credit',
            'equity'    => 'credit',
            'revenue'   => 'credit',
        ];

        foreach ($groups as $groupData) {
            $accounts = $groupData['accounts'];
            unset($groupData['accounts']);

            $group = AccountGroup::create([
                'company_id' => $company->id,
                'name'       => $groupData['name'],
                'type'       => $groupData['type'],
                'sort_order' => $groupData['sort_order'],
            ]);

            foreach ($accounts as $accountData) {
                Account::create([
                    'company_id'       => $company->id,
                    'account_group_id' => $group->id,
                    'code'             => $accountData['code'],
                    'name'             => $accountData['name'],
                    'type'             => $groupData['type'],
                    'normal_balance'   => $normalBalanceMap[$groupData['type']],
                    'is_system'        => $accountData['is_system'],
                    'is_active'        => true,
                ]);
            }
        }
    }
}