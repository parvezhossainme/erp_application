<?php

namespace App\Services;

use App\Models\AccountType;
use App\Models\ChartOfAccount;
use App\Support\CacheVersion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Resolves and updates the accounts automatic postings use as their default
 * debit/credit accounts. Each purpose is stored as `automated_key` on the
 * chart_of_accounts row, so a purpose maps to exactly one leaf account.
 */
class AutomatedAccountService
{
    public const PETTY_CASH = 'petty_cash';

    public const ACCOUNTS_RECEIVABLE = 'accounts_receivable';

    public const INVENTORY = 'inventory';

    public const EMPLOYEE_ADVANCES = 'employee_advances';

    public const ACCOUNTS_PAYABLE = 'accounts_payable';

    public const SALARY_PAYABLE = 'salary_payable';

    public const OWNER_CAPITAL = 'owner_capital';

    public const SALES_REVENUE = 'sales_revenue';

    public const PURCHASES = 'purchases';

    public const SALARY_EXPENSE = 'salary_expense';

    public const BANK_CHARGES = 'bank_charges';

    /**
     * @var array<string, array{label: string, default_number: string, account_type_id: int}>
     */
    public const DEFINITIONS = [
        self::PETTY_CASH => [
            'label' => 'Petty Cash',
            'default_number' => LedgerPostingService::PETTY_CASH_NUMBER,
            'account_type_id' => AccountType::ASSET,
        ],
        self::ACCOUNTS_RECEIVABLE => [
            'label' => 'Accounts Receivable (Control)',
            'default_number' => LedgerPostingService::ACCOUNTS_RECEIVABLE_NUMBER,
            'account_type_id' => AccountType::ASSET,
        ],
        self::INVENTORY => [
            'label' => 'Inventory / Stock',
            'default_number' => LedgerPostingService::INVENTORY_NUMBER,
            'account_type_id' => AccountType::ASSET,
        ],
        self::EMPLOYEE_ADVANCES => [
            'label' => 'Employee Advances',
            'default_number' => LedgerPostingService::EMPLOYEE_ADVANCE_NUMBER,
            'account_type_id' => AccountType::ASSET,
        ],
        self::ACCOUNTS_PAYABLE => [
            'label' => 'Accounts Payable (Control)',
            'default_number' => LedgerPostingService::ACCOUNTS_PAYABLE_NUMBER,
            'account_type_id' => AccountType::LIABILITY,
        ],
        self::SALARY_PAYABLE => [
            'label' => 'Salary Payable',
            'default_number' => LedgerPostingService::SALARY_PAYABLE_NUMBER,
            'account_type_id' => AccountType::LIABILITY,
        ],
        self::OWNER_CAPITAL => [
            'label' => 'Owner Capital',
            'default_number' => LedgerPostingService::CAPITAL_NUMBER,
            'account_type_id' => AccountType::OWNER_EQUITY,
        ],
        self::SALES_REVENUE => [
            'label' => 'Sales Revenue',
            'default_number' => LedgerPostingService::SALES_REVENUE_NUMBER,
            'account_type_id' => AccountType::REVENUE,
        ],
        self::PURCHASES => [
            'label' => 'Purchases',
            'default_number' => LedgerPostingService::PURCHASE_NUMBER,
            'account_type_id' => AccountType::EXPENSE,
        ],
        self::SALARY_EXPENSE => [
            'label' => 'Salaries & Wages',
            'default_number' => LedgerPostingService::SALARY_EXPENSE_NUMBER,
            'account_type_id' => AccountType::EXPENSE,
        ],
        self::BANK_CHARGES => [
            'label' => 'Bank Charges',
            'default_number' => LedgerPostingService::BANK_CHARGES_NUMBER,
            'account_type_id' => AccountType::EXPENSE,
        ],
    ];

    /**
     * The account currently assigned to an automated purpose, falling back to
     * its default account number when no account carries the key yet.
     */
    public function account(string $key): ?ChartOfAccount
    {
        $definition = self::DEFINITIONS[$key] ?? null;

        if (! $definition) {
            return null;
        }

        $mapped = ChartOfAccount::withTrashed()->where('automated_key', $key)->first();

        if ($mapped) {
            return $mapped->trashed() ? null : $mapped;
        }

        return ChartOfAccount::query()
            ->where('account_number', $definition['default_number'])
            ->first();
    }

    public function accountId(string $key): ?int
    {
        return $this->account($key)?->id;
    }

    /**
     * @return array<int, int>
     */
    public function automatedAccountIds(): array
    {
        $ids = ChartOfAccount::query()
            ->whereNotNull('automated_key')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $assignedKeys = ChartOfAccount::withTrashed()
            ->whereNotNull('automated_key')
            ->pluck('automated_key')
            ->all();

        foreach (self::DEFINITIONS as $key => $definition) {
            if (in_array($key, $assignedKeys, true)) {
                continue;
            }

            $id = ChartOfAccount::query()
                ->where('account_number', $definition['default_number'])
                ->value('id');

            if ($id) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    public function isAutomatedAccount(ChartOfAccount $account): bool
    {
        return $account->automated_key !== null
            || in_array((int) $account->id, $this->automatedAccountIds(), true);
    }

    /**
     * Definitions with their current account, for the Automated Accounts modal.
     *
     * @return array<int, array{key: string, label: string, account_type_id: int, account_type: ?string, account_id: ?int, account_number: ?string, account_name: ?string}>
     */
    public function settings(): array
    {
        return Cache::remember(
            CacheVersion::keyFor(
                CacheVersion::AUTOMATED_ACCOUNTS,
                'settings:'.CacheVersion::current(CacheVersion::ACCOUNT_TYPES),
            ),
            now()->addDay(),
            fn () => $this->buildSettings(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, account_type_id: int, account_type: ?string, account_id: ?int, account_number: ?string, account_name: ?string}>
     */
    private function buildSettings(): array
    {
        $mapped = ChartOfAccount::withTrashed()
            ->whereNotNull('automated_key')
            ->get(['id', 'account_number', 'name', 'automated_key', 'account_type_id', 'deleted_at'])
            ->keyBy('automated_key');

        $typeNames = AccountType::query()->pluck('name', 'id');

        $settings = [];

        foreach (self::DEFINITIONS as $key => $definition) {
            $mapping = $mapped->get($key);

            $account = $mapping
                ? ($mapping->trashed() ? null : $mapping)
                : ChartOfAccount::query()
                    ->where('account_number', $definition['default_number'])
                    ->first(['id', 'account_number', 'name', 'account_type_id']);

            $settings[] = [
                'key' => $key,
                'label' => $definition['label'],
                'account_type_id' => $definition['account_type_id'],
                'account_type' => $typeNames[$definition['account_type_id']] ?? null,
                'account_id' => $account?->id,
                'account_number' => $account?->account_number,
                'account_name' => $account?->name,
            ];
        }

        return $settings;
    }

    /**
     * Move the automated keys to the selected accounts.
     *
     * @param  array<string, int>  $accounts
     * @return array<int, array{key: string, label: string, account_type_id: int, account_type: ?string, account_id: ?int, account_number: ?string, account_name: ?string}>
     */
    public function update(array $accounts): array
    {
        DB::transaction(function () use ($accounts) {
            $keys = array_keys(self::DEFINITIONS);

            // Include trashed rows: the unique index covers them too, so a key
            // left on a soft-deleted account would block reassignment.
            ChartOfAccount::withTrashed()
                ->whereIn('automated_key', $keys)
                ->update([
                    'automated_key' => null,
                    'updated_by' => Auth::id(),
                ]);

            foreach ($keys as $key) {
                $accountId = (int) ($accounts[$key] ?? 0);

                if ($accountId <= 0) {
                    continue;
                }

                ChartOfAccount::query()
                    ->whereKey($accountId)
                    ->update([
                        'automated_key' => $key,
                        'updated_by' => Auth::id(),
                    ]);
            }
        });

        // The query-builder updates above bypass model events.
        CacheVersion::bump(CacheVersion::AUTOMATED_ACCOUNTS);
        CacheVersion::bump(CacheVersion::CHART_OF_ACCOUNTS);

        return $this->settings();
    }
}
