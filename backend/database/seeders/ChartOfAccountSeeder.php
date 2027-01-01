<?php

namespace Database\Seeders;

use App\Models\AccountType;
use App\Models\ChartOfAccount;
use App\Services\AutomatedAccountService;
use Illuminate\Database\Seeder;

class ChartOfAccountSeeder extends Seeder
{
    /**
     * Predefined ledger accounts that are not part of the previous
     * dev-phme chart, seeded inactive until they are needed.
     *
     * @var array<int, string>
     */
    protected array $inactiveLedgers = [
        '1140', '1160', '1180', '1192', '1193', '1195', '1196', '1197',
        '1210', '1220', '1230', '1250', '1260', '1270', '1280', '1290', '1291', '1292', '1293', '1294',
        '2130', '2140', '2150', '2160', '2180', '2191', '2192', '2193', '2194', '2195',
        '2220', '2230', '2240', '2250', '2260',
        '3120', '3130', '3140', '3220', '3240',
        '4130', '4140', '4150', '4160', '4210', '4220', '4230',
        '5110', '5130', '5140', '5150', '5160',
        '5270', '5280', '5290', '5291', '5292', '5293', '5294', '5295', '5296',
        '5320', '5330', '5340', '5410', '5420', '5430',
    ];

    /**
     * Main account groups.
     *
     * @var array<int, array{number: string, name: string, type: int}>
     */
    protected array $groups = [
        [
            'number' => '1000',
            'name' => 'Assets',
            'type' => AccountType::ASSET,
        ],
        [
            'number' => '2000',
            'name' => 'Liabilities',
            'type' => AccountType::LIABILITY,
        ],
        [
            'number' => '3000',
            'name' => "Owner's Equity",
            'type' => AccountType::OWNER_EQUITY,
        ],
        [
            'number' => '4000',
            'name' => 'Revenue',
            'type' => AccountType::REVENUE,
        ],
        [
            'number' => '5000',
            'name' => 'Expenses',
            'type' => AccountType::EXPENSE,
        ],
    ];

    /**
     * Subgroups under main accounts.
     *
     * @var array<int, array{number: string, name: string, parent: string, type: int}>
     */
    protected array $subgroups = [
        // ASSETS
        ['number' => '1100', 'name' => 'Current Assets', 'parent' => '1000', 'type' => AccountType::ASSET],
        ['number' => '1200', 'name' => 'Non-Current Assets', 'parent' => '1000', 'type' => AccountType::ASSET],

        // LIABILITIES
        ['number' => '2100', 'name' => 'Current Liabilities', 'parent' => '2000', 'type' => AccountType::LIABILITY],
        ['number' => '2200', 'name' => 'Non-Current Liabilities', 'parent' => '2000', 'type' => AccountType::LIABILITY],

        // EQUITY
        ['number' => '3100', 'name' => 'Capital & Contributions', 'parent' => '3000', 'type' => AccountType::OWNER_EQUITY],
        ['number' => '3200', 'name' => 'Retained Earnings', 'parent' => '3000', 'type' => AccountType::OWNER_EQUITY],

        // REVENUE
        ['number' => '4100', 'name' => 'Operating Revenue', 'parent' => '4000', 'type' => AccountType::REVENUE],
        ['number' => '4200', 'name' => 'Other Income', 'parent' => '4000', 'type' => AccountType::REVENUE],

        // EXPENSES
        ['number' => '5100', 'name' => 'Cost of Sales', 'parent' => '5000', 'type' => AccountType::EXPENSE],
        ['number' => '5200', 'name' => 'Operating Expenses', 'parent' => '5000', 'type' => AccountType::EXPENSE],
        ['number' => '5300', 'name' => 'Financial Expenses', 'parent' => '5000', 'type' => AccountType::EXPENSE],
        ['number' => '5400', 'name' => 'Other Expenses', 'parent' => '5000', 'type' => AccountType::EXPENSE],
    ];

    /**
     * Transaction ledger accounts, parented under their subgroup.
     *
     * @var array<int, array{number: string, name: string, parent: string, type: int}>
     */
    protected array $ledgers = [
        // =====================================================
        // 1100 - CURRENT ASSETS
        // =====================================================

        ['number' => '1110', 'name' => 'Petty Cash', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1130', 'name' => 'Bank Accounts', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1140', 'name' => 'Mobile Financial Accounts', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1150', 'name' => 'Accounts Receivable (Control)', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1160', 'name' => 'Allowance for Doubtful Accounts', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1170', 'name' => 'Inventory / Stock', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1180', 'name' => 'Inventory in Transit', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1190', 'name' => 'Supplier Advances', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1191', 'name' => 'Employee Advances', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1192', 'name' => 'Prepaid Rent', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1193', 'name' => 'Prepaid Insurance', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1194', 'name' => 'Other Prepaid Expenses', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1195', 'name' => 'Short-term Security Deposits', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1196', 'name' => 'Interest Receivable', 'parent' => '1100', 'type' => AccountType::ASSET],
        ['number' => '1197', 'name' => 'Other Receivables', 'parent' => '1100', 'type' => AccountType::ASSET],

        // =====================================================
        // 1200 - NON-CURRENT ASSETS
        // =====================================================

        ['number' => '1210', 'name' => 'Land', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1220', 'name' => 'Buildings', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1230', 'name' => 'Furniture & Fixtures', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1240', 'name' => 'Office Equipment', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1250', 'name' => 'Computers & IT Equipment', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1260', 'name' => 'Vehicles', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1270', 'name' => 'Machinery & Equipment', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1280', 'name' => 'Leasehold Improvements', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1290', 'name' => 'Accumulated Depreciation', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1291', 'name' => 'Intangible Assets', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1292', 'name' => 'Software & Licenses', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1293', 'name' => 'Long-term Investments', 'parent' => '1200', 'type' => AccountType::ASSET],
        ['number' => '1294', 'name' => 'Long-term Security Deposits', 'parent' => '1200', 'type' => AccountType::ASSET],

        // =====================================================
        // 2100 - CURRENT LIABILITIES
        // =====================================================

        ['number' => '2110', 'name' => 'Accounts Payable (Control)', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2120', 'name' => 'Salary Payable', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2130', 'name' => 'Commission Payable', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2140', 'name' => 'Employee Reimbursement Payable', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2150', 'name' => 'VAT Payable', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2160', 'name' => 'Sales Tax Payable', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2170', 'name' => 'Income Tax Payable', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2180', 'name' => 'Customer Advances (Unearned Revenue)', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2190', 'name' => 'Accrued Expenses', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2191', 'name' => 'Short-term Loans Payable', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2192', 'name' => 'Current Portion of Long-term Debt', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2193', 'name' => 'Advance Payment Cheques Issued', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2194', 'name' => 'Interest Payable', 'parent' => '2100', 'type' => AccountType::LIABILITY],
        ['number' => '2195', 'name' => 'Other Current Liabilities', 'parent' => '2100', 'type' => AccountType::LIABILITY],

        // =====================================================
        // 2200 - NON-CURRENT LIABILITIES
        // =====================================================

        ['number' => '2210', 'name' => 'Long-term Bank Loans', 'parent' => '2200', 'type' => AccountType::LIABILITY],
        ['number' => '2220', 'name' => "Director's Loan Payable", 'parent' => '2200', 'type' => AccountType::LIABILITY],
        ['number' => '2230', 'name' => 'Shareholder Loans', 'parent' => '2200', 'type' => AccountType::LIABILITY],
        ['number' => '2240', 'name' => 'Lease Liabilities', 'parent' => '2200', 'type' => AccountType::LIABILITY],
        ['number' => '2250', 'name' => 'Deferred Tax Liabilities', 'parent' => '2200', 'type' => AccountType::LIABILITY],
        ['number' => '2260', 'name' => 'Other Long-term Liabilities', 'parent' => '2200', 'type' => AccountType::LIABILITY],

        // =====================================================
        // 3100 - CAPITAL & CONTRIBUTIONS
        // =====================================================

        ['number' => '3110', 'name' => 'Owner Capital', 'parent' => '3100', 'type' => AccountType::OWNER_EQUITY],
        ['number' => '3120', 'name' => 'Additional Capital Contributions', 'parent' => '3100', 'type' => AccountType::OWNER_EQUITY],
        ['number' => '3130', 'name' => 'Share Capital', 'parent' => '3100', 'type' => AccountType::OWNER_EQUITY],
        ['number' => '3140', 'name' => 'Share Premium', 'parent' => '3100', 'type' => AccountType::OWNER_EQUITY],

        // =====================================================
        // 3200 - RETAINED EARNINGS
        // =====================================================

        ['number' => '3210', 'name' => 'Retained Earnings', 'parent' => '3200', 'type' => AccountType::OWNER_EQUITY],
        ['number' => '3220', 'name' => 'Current Year Earnings', 'parent' => '3200', 'type' => AccountType::OWNER_EQUITY],
        ['number' => '3230', 'name' => 'Owner Drawings', 'parent' => '3200', 'type' => AccountType::OWNER_EQUITY],
        ['number' => '3240', 'name' => 'Dividend Payable / Appropriation', 'parent' => '3200', 'type' => AccountType::OWNER_EQUITY],

        // =====================================================
        // 4100 - OPERATING REVENUE
        // =====================================================

        ['number' => '4110', 'name' => 'Sales Revenue', 'parent' => '4100', 'type' => AccountType::REVENUE],
        ['number' => '4120', 'name' => 'Service Income', 'parent' => '4100', 'type' => AccountType::REVENUE],
        ['number' => '4130', 'name' => 'Product Sales', 'parent' => '4100', 'type' => AccountType::REVENUE],
        ['number' => '4140', 'name' => 'Sales Returns & Allowances', 'parent' => '4100', 'type' => AccountType::REVENUE],
        ['number' => '4150', 'name' => 'Sales Discounts', 'parent' => '4100', 'type' => AccountType::REVENUE],
        ['number' => '4160', 'name' => 'Commission Income', 'parent' => '4100', 'type' => AccountType::REVENUE],

        // =====================================================
        // 4200 - OTHER INCOME
        // =====================================================

        ['number' => '4210', 'name' => 'Interest Income', 'parent' => '4200', 'type' => AccountType::REVENUE],
        ['number' => '4220', 'name' => 'Rental Income', 'parent' => '4200', 'type' => AccountType::REVENUE],
        ['number' => '4230', 'name' => 'Gain on Asset Disposal', 'parent' => '4200', 'type' => AccountType::REVENUE],
        ['number' => '4240', 'name' => 'Other Income', 'parent' => '4200', 'type' => AccountType::REVENUE],

        // =====================================================
        // 5100 - COST OF SALES
        // =====================================================

        ['number' => '5110', 'name' => 'Cost of Goods Sold', 'parent' => '5100', 'type' => AccountType::EXPENSE],
        ['number' => '5120', 'name' => 'Purchases', 'parent' => '5100', 'type' => AccountType::EXPENSE],
        ['number' => '5130', 'name' => 'Purchase Returns & Allowances', 'parent' => '5100', 'type' => AccountType::EXPENSE],
        ['number' => '5140', 'name' => 'Purchase Discounts', 'parent' => '5100', 'type' => AccountType::EXPENSE],
        ['number' => '5150', 'name' => 'Freight & Carriage Inward', 'parent' => '5100', 'type' => AccountType::EXPENSE],
        ['number' => '5160', 'name' => 'Direct Labour', 'parent' => '5100', 'type' => AccountType::EXPENSE],

        // =====================================================
        // 5200 - OPERATING EXPENSES
        // =====================================================

        ['number' => '5210', 'name' => 'Salaries & Wages', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5220', 'name' => 'Rent Expense', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5230', 'name' => 'Utilities Expense', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5240', 'name' => 'Office Expenses', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5250', 'name' => 'Repairs & Maintenance', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5260', 'name' => 'Transportation & Logistics', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5270', 'name' => 'Marketing & Advertising', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5280', 'name' => 'Insurance Expense', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5290', 'name' => 'Professional & Consultancy Fees', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5291', 'name' => 'Telephone & Internet', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5292', 'name' => 'Depreciation Expense', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5293', 'name' => 'Bad Debt Expense', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5294', 'name' => 'Travel & Accommodation', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5295', 'name' => 'Training & Development', 'parent' => '5200', 'type' => AccountType::EXPENSE],
        ['number' => '5296', 'name' => 'Security Expense', 'parent' => '5200', 'type' => AccountType::EXPENSE],

        // =====================================================
        // 5300 - FINANCIAL EXPENSES
        // =====================================================

        ['number' => '5310', 'name' => 'Bank Charges', 'parent' => '5300', 'type' => AccountType::EXPENSE],
        ['number' => '5320', 'name' => 'Interest Expense', 'parent' => '5300', 'type' => AccountType::EXPENSE],
        ['number' => '5330', 'name' => 'Loan Processing Fees', 'parent' => '5300', 'type' => AccountType::EXPENSE],
        ['number' => '5340', 'name' => 'Foreign Exchange Loss', 'parent' => '5300', 'type' => AccountType::EXPENSE],

        // =====================================================
        // 5400 - OTHER EXPENSES
        // =====================================================

        ['number' => '5410', 'name' => 'Taxes & Licenses Expense', 'parent' => '5400', 'type' => AccountType::EXPENSE],
        ['number' => '5420', 'name' => 'Donations & Contributions', 'parent' => '5400', 'type' => AccountType::EXPENSE],
        ['number' => '5430', 'name' => 'Loss on Asset Disposal', 'parent' => '5400', 'type' => AccountType::EXPENSE],
        ['number' => '5440', 'name' => 'Miscellaneous Expenses', 'parent' => '5400', 'type' => AccountType::EXPENSE],
    ];

    /**
     * Run the database seeds.
     *
     * Creates accounts in hierarchical order. Safe to re-run: accounts are
     * matched by their number.
     */
    public function run(): void
    {
        $accounts = [];

        // 1. Create main account groups.
        foreach ($this->groups as $group) {
            $accounts[$group['number']] = $this->seedAccount(
                $group['number'],
                $group['name'],
                $group['type'],
                null,
                isTransaction: false,
            );
        }

        // 2. Create subgroups.
        foreach ($this->subgroups as $group) {
            $parent = $accounts[$group['parent']] ?? null;

            if (! $parent) {
                throw new \RuntimeException("Parent account {$group['parent']} not found.");
            }

            $accounts[$group['number']] = $this->seedAccount(
                $group['number'],
                $group['name'],
                $group['type'],
                $parent,
                isTransaction: false,
            );
        }

        // 3. Create transaction ledger accounts.
        foreach ($this->ledgers as $ledger) {
            $parent = $accounts[$ledger['parent']] ?? null;

            if (! $parent) {
                throw new \RuntimeException("Parent account {$ledger['parent']} not found.");
            }

            $accounts[$ledger['number']] = $this->seedAccount(
                $ledger['number'],
                $ledger['name'],
                $ledger['type'],
                $parent,
                isTransaction: true,
            );
        }

        $this->seedAutomatedKeys();
    }

    /**
     * Assign the automated posting key to each default account when no
     * account currently holds it, so existing custom mappings are preserved.
     */
    private function seedAutomatedKeys(): void
    {
        foreach (AutomatedAccountService::DEFINITIONS as $key => $definition) {
            if (ChartOfAccount::withTrashed()->where('automated_key', $key)->exists()) {
                continue;
            }

            $account = ChartOfAccount::query()
                ->where('account_number', $definition['default_number'])
                ->whereNull('automated_key')
                ->first();

            if ($account) {
                $account->forceFill(['automated_key' => $key])->save();
            }
        }
    }

    /**
     * Create an account if it is missing, matched by its number. Existing
     * accounts are left untouched so manual renames, status changes and
     * pending edits are not overwritten by re-seeding.
     */
    private function seedAccount(string $number, string $name, int $accountTypeId, ?ChartOfAccount $parent, bool $isTransaction): ChartOfAccount
    {
        $account = ChartOfAccount::query()->firstOrCreate(
            ['account_number' => $number],
            [
                'name' => $name,
                'account_type_id' => $accountTypeId,
                'parent_id' => $parent?->id,
                'opening_date' => today(),
                'active_status' => ! in_array($number, $this->inactiveLedgers, true),
                'is_transaction' => $isTransaction,
                'is_predefined' => true,
            ],
        );

        // The predefined chart is approved by the system, so the automatic postings can use it.
        if ($account->wasRecentlyCreated && ! $account->isApproved()) {
            $account->forceFill(['approved_at' => now()])->save();
        }

        return $account;
    }
}
