<?php

namespace App\Services;

use App\Models\AccountTransaction;
use App\Models\AccountTransactionDetail;
use App\Models\ChartOfAccount;
use App\Support\CacheVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Posts journal entries to the general ledger the way the payroll_software
 * Account module does: each posting is an `account_transactions` header plus
 * its debit and credit lines in `account_transaction_details`. Account
 * balances are never stored; they are always summed from those lines.
 *
 * Also resolves the predefined accounts (as seeded by ChartOfAccountSeeder)
 * that automatic postings use.
 */
class LedgerPostingService
{
    public const PETTY_CASH_NUMBER = '1110';

    public const BANK_ACCOUNTS_NUMBER = '1130';

    public const CURRENT_ASSETS_NUMBER = '1100';

    public const ACCOUNTS_RECEIVABLE_NUMBER = '1150';

    public const INVENTORY_NUMBER = '1170';

    public const EMPLOYEE_ADVANCE_NUMBER = '1191';

    public const ACCOUNTS_PAYABLE_NUMBER = '2110';

    public const SALARY_PAYABLE_NUMBER = '2120';

    public const CAPITAL_NUMBER = '3110';

    public const SALES_REVENUE_NUMBER = '4110';

    public const PURCHASE_NUMBER = '5120';

    public const SALARY_EXPENSE_NUMBER = '5210';

    /**
     * Bank charges (and fund transfer VAT) are a financial expense.
     */
    public const BANK_CHARGES_NUMBER = '5310';

    public function __construct(private readonly AutomatedAccountService $automatedAccounts) {}

    public function predefinedAccount(string $accountNumber): ?ChartOfAccount
    {
        return ChartOfAccount::query()->where('account_number', $accountNumber)->first();
    }

    /**
     * The account configured for an automated posting purpose (see
     * AutomatedAccountService::DEFINITIONS), falling back to its default
     * account number when no account carries the key yet.
     */
    public function automatedAccount(string $key): ?ChartOfAccount
    {
        return $this->automatedAccounts->account($key);
    }

    public function automatedAccountId(string $key): ?int
    {
        return $this->automatedAccounts->accountId($key);
    }

    /**
     * @return array<int, int>
     */
    public function automatedAccountIds(): array
    {
        return $this->automatedAccounts->automatedAccountIds();
    }

    public function isAutomatedAccount(ChartOfAccount $account): bool
    {
        return $this->automatedAccounts->isAutomatedAccount($account);
    }

    /**
     * The top-level group account of a type (e.g. "Assets", "Owner's Equity"),
     * which the payroll module uses as the balancing side of opening balances.
     */
    public function rootAccount(int $accountTypeId): ?ChartOfAccount
    {
        return ChartOfAccount::query()
            ->where('account_type_id', $accountTypeId)
            ->whereNull('parent_id')
            ->orderBy('id')
            ->first();
    }

    /**
     * Record a journal entry. Zero-amount lines are skipped, and the entry is
     * refused unless its debits equal its credits.
     *
     * @param  array{tr_no?: ?string, date: string, general_particular?: ?string, reversal_of_id?: ?int}  $header
     * @param  array<int, array{account_id: int, debit?: float, credit?: float, particular?: ?string}>  $lines
     */
    public function post(?Model $source, array $header, array $lines): AccountTransaction
    {
        $entry = DB::transaction(function () use ($source, $header, $lines) {
            $lines = $this->balancedLines($lines);
            $this->ensurePostableLines($lines);

            $entry = new AccountTransaction([
                ...$header,
                'approved_by' => Auth::id(),
                'created_by' => Auth::id(),
            ]);
            $entry->source()->associate($source);
            $entry->save();

            $entry->details()->createMany($lines);

            return $entry;
        });

        CacheVersion::bump(CacheVersion::LEDGER);

        return $entry;
    }

    /**
     * Rewrite an existing entry in place, e.g. after the sale it belongs to
     * was edited, so the ledger holds one entry per document rather than a
     * trail of adjustments.
     *
     * @param  array{tr_no?: ?string, date?: string, general_particular?: ?string}  $header
     * @param  array<int, array{account_id: int, debit?: float, credit?: float, particular?: ?string}>  $lines
     */
    public function repost(AccountTransaction $entry, array $header, array $lines): AccountTransaction
    {
        $entry = DB::transaction(function () use ($entry, $header, $lines) {
            $lines = $this->balancedLines($lines);
            $this->ensurePostableLines($lines);

            $entry = AccountTransaction::query()->lockForUpdate()->findOrFail($entry->id);

            if ($entry->reversal_of_id !== null || $entry->reversal()->exists()) {
                throw new LogicException('A posted entry that has a reversal cannot be rewritten. Reverse the document and post it again.');
            }

            $entry->update($header);
            $entry->details()->delete();
            $entry->details()->createMany($lines);

            return $entry->unsetRelation('details');
        });

        CacheVersion::bump(CacheVersion::LEDGER);

        return $entry;
    }

    /**
     * The journal entry a record posted, if any.
     */
    public function entryFor(Model $source): ?AccountTransaction
    {
        return AccountTransaction::query()->whereMorphedTo('source', $source)->whereNull('reversal_of_id')->latest('id')->first();
    }

    /**
     * The entry currently on the books for a record: its latest posting only
     * while that posting has not been cancelled by a reversal.
     */
    public function activeEntryFor(Model $source): ?AccountTransaction
    {
        return AccountTransaction::query()
            ->whereMorphedTo('source', $source)
            ->whereNull('reversal_of_id')
            ->whereDoesntHave('reversal')
            ->latest('id')
            ->first();
    }

    /**
     * Cancel every entry a record posted with a mirror-image reversal entry
     * (debits become credits), keeping the originals as accounting history.
     * Entries already reversed are skipped, so calling this twice never
     * double-reverses.
     */
    public function postReversal(Model $source, string $generalParticular, ?string $date = null): void
    {
        DB::transaction(function () use ($source, $generalParticular, $date) {
            AccountTransaction::query()
                ->whereMorphedTo('source', $source)
                ->whereNull('reversal_of_id')
                ->whereDoesntHave('reversal')
                ->with('details')
                ->lockForUpdate()
                ->get()
                ->each(fn (AccountTransaction $entry) => $this->post($source, [
                    'tr_no' => $entry->tr_no,
                    'date' => $date ?? today()->toDateString(),
                    'general_particular' => $generalParticular,
                    'reversal_of_id' => $entry->id,
                ], $entry->details->map(fn (AccountTransactionDetail $line) => [
                    'account_id' => $line->chart_of_account_id,
                    'debit' => (float) $line->credit,
                    'credit' => (float) $line->debit,
                    'particular' => "Reversal: {$line->particular}",
                ])->all()));
        });
    }

    /**
     * Remove every journal entry a record posted, as the payroll module does
     * when the record itself is deleted.
     */
    public function reverse(Model $source): void
    {
        $this->postReversal($source, 'Reversal of the document');
    }

    /**
     * Only leaf transaction accounts can receive journal lines: never a group
     * parent with children.
     *
     * @param  array<int, array{chart_of_account_id: int, debit: float, credit: float, particular: ?string}>  $lines
     */
    private function ensurePostableLines(array $lines): void
    {
        $ids = array_values(array_unique(array_column($lines, 'chart_of_account_id')));
        $accounts = ChartOfAccount::query()->whereIn('id', $ids)->get()->keyBy('id');
        $parentsWithChildren = ChartOfAccount::query()
            ->whereIn('parent_id', $ids)
            ->distinct()
            ->pluck('parent_id')
            ->flip();

        foreach ($lines as $line) {
            $account = $accounts->get($line['chart_of_account_id']);

            if (! $account || ! $account->is_transaction || $parentsWithChildren->has($account->id)) {
                $label = $account ? trim(($account->account_number ?? '').' '.$account->name) : '#'.$line['chart_of_account_id'];

                throw new LogicException("Journal line account {$label} cannot receive entries because it is a group or non-transaction account.");
            }
        }
    }

    /**
     * @param  array<int, array{account_id: int, debit?: float, credit?: float, particular?: ?string}>  $lines
     * @return array<int, array{chart_of_account_id: int, debit: float, credit: float, particular: ?string}>
     */
    private function balancedLines(array $lines): array
    {
        $balanced = [];

        foreach ($lines as $line) {
            $debit = $this->toMinorUnits($line['debit'] ?? 0);
            $credit = $this->toMinorUnits($line['credit'] ?? 0);

            if ($debit === 0 && $credit === 0) {
                continue;
            }

            if ($debit < 0 || $credit < 0) {
                throw new LogicException('A journal line cannot have a negative debit or credit.');
            }

            if ($debit > 0 && $credit > 0) {
                throw new LogicException('A journal line must be either a debit or a credit, not both.');
            }

            $balanced[] = [
                'chart_of_account_id' => $line['account_id'],
                'debit' => $this->fromMinorUnits($debit),
                'credit' => $this->fromMinorUnits($credit),
                'particular' => $line['particular'] ?? null,
            ];
        }

        $debit = array_sum(array_map(fn (array $line): int => $this->toMinorUnits($line['debit']), $balanced));
        $credit = array_sum(array_map(fn (array $line): int => $this->toMinorUnits($line['credit']), $balanced));

        if ($balanced === [] || $debit !== $credit) {
            throw new LogicException('A journal entry must balance: debits '.$this->fromMinorUnits($debit).', credits '.$this->fromMinorUnits($credit).'.');
        }

        return $balanced;
    }

    /**
     * Convert a decimal amount to exact minor units at the ledger's two
     * decimal places, so equality checks never depend on float rounding.
     */
    private function toMinorUnits(int|float|string $amount): int
    {
        if (! is_numeric($amount)) {
            throw new LogicException('A journal amount must be numeric.');
        }

        $value = (float) $amount;

        if (abs(round($value, 2) - $value) > 0.0000001) {
            throw new LogicException('A journal amount cannot have fractions smaller than one paisa.');
        }

        return (int) round($value * 100);
    }

    private function fromMinorUnits(int $amount): string
    {
        $sign = $amount < 0 ? '-' : '';
        $amount = abs($amount);

        return sprintf('%s%d.%02d', $sign, intdiv($amount, 100), $amount % 100);
    }
}
