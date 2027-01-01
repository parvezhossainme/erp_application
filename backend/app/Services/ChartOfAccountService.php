<?php

namespace App\Services;

use App\Models\AccountTransaction;
use App\Models\AccountTransactionDetail;
use App\Models\AccountType;
use App\Models\ChartOfAccount;
use App\Support\CacheVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChartOfAccountService
{
    public function __construct(
        private readonly LedgerPostingService $ledgerPostingService,
        private readonly ApprovalService $approvalService,
    ) {}

    /**
     * @param  bool|null  $transactionOnly  Restrict to (non-)transaction accounts, or null for all.
     * @param  bool|null  $closed  Restrict to closed or open accounts, or null for all.
     */
    public function paginate(
        int $perPage = 15,
        ?string $search = null,
        ?int $accountTypeId = null,
        ?int $parentId = null,
        ?bool $active = null,
        ?bool $transactionOnly = null,
        ?bool $closed = null,
        ?bool $approved = null,
    ): LengthAwarePaginator {
        $paginator = $this->filtered($search, $accountTypeId, $parentId, $active, $transactionOnly, $closed, $approved)
            ->with(['accountType:id,name,normal_balance', 'parent:id,name', 'creator:id,name', 'approver:id,name'])
            ->withLedgerTotals()
            ->paginate($perPage);

        $this->setSiblingLevels($paginator);

        return $paginator;
    }

    /**
     * Compute each account's depth below its parents from one parent map
     * instead of walking the parent chain with a query per row.
     */
    private function setSiblingLevels(LengthAwarePaginator $paginator): void
    {
        $accounts = $paginator->getCollection();

        if ($accounts->isEmpty()) {
            return;
        }

        $parents = ChartOfAccount::withTrashed()->pluck('parent_id', 'id');

        foreach ($accounts as $account) {
            $level = 0;
            $parentId = $account->parent_id;
            $seen = [];

            while ($parentId && ! isset($seen[$parentId])) {
                $seen[$parentId] = true;
                $level++;
                $parentId = $parents->get($parentId);
            }

            $account->setAttribute('sibling_level', $level);
        }
    }

    /**
     * Every matching account, unpaginated, with only the fields an account
     * dropdown shows or filters on (no balances or audit details).
     * Takes the same filters as paginate().
     *
     * When `$includeGroups` is true, the ancestor group accounts of the
     * matching accounts are included too (marked `is_selectable = false`) so a
     * picker can show the hierarchy with parents as non-selectable headers.
     *
     * @return Collection<int, array{id: int, account_number: ?string, name: string, account_type_id: int, account_type: ?string, parent_id: ?int, sibling_level: int, is_transaction: bool, is_closed: bool, has_children: bool, is_selectable: bool}>
     */
    public function options(
        ?string $search = null,
        ?int $accountTypeId = null,
        ?int $parentId = null,
        ?bool $active = null,
        ?bool $transactionOnly = null,
        ?bool $closed = null,
        ?bool $approved = null,
        bool $includeGroups = false,
    ): Collection {
        $cacheKey = CacheVersion::keyFor(
            CacheVersion::CHART_OF_ACCOUNTS,
            'options:'.CacheVersion::current(CacheVersion::ACCOUNT_TYPES).':'.md5(serialize([
                $search, $accountTypeId, $parentId, $active, $transactionOnly, $closed, $approved, $includeGroups,
            ])),
        );

        $options = Cache::remember($cacheKey, now()->addDay(), function () use ($search, $accountTypeId, $parentId, $active, $transactionOnly, $closed, $approved, $includeGroups) {
            $accounts = $this->filtered($search, $accountTypeId, $parentId, $active, $transactionOnly, $closed, $approved)
                ->with('accountType:id,name')
                ->get(['id', 'account_number', 'name', 'account_type_id', 'parent_id', 'is_transaction', 'is_closed', 'active_status', 'approved_at']);

            if ($includeGroups) {
                $accounts = $this->withAncestorGroups($accounts);
            }

            return $this->mapOptionAccounts($accounts)->all();
        });

        return collect($options);
    }

    /**
     * The open cash/bank (asset transaction) accounts money can be paid from
     * or received into, with their group ancestors for the dropdown hierarchy.
     * Excludes Employee Advances, which is not a payment source.
     *
     * @return Collection<int, array{id: int, account_number: ?string, name: string, account_type_id: int, account_type: ?string, parent_id: ?int, sibling_level: int, is_transaction: bool, is_closed: bool, has_children: bool, is_selectable: bool}>
     */
    public function paymentAccountOptions(): Collection
    {
        $cacheKey = CacheVersion::keyFor(
            CacheVersion::CHART_OF_ACCOUNTS,
            'payment-accounts:'.CacheVersion::current(CacheVersion::AUTOMATED_ACCOUNTS).':'.CacheVersion::current(CacheVersion::ACCOUNT_TYPES),
        );

        $options = Cache::remember($cacheKey, now()->addDay(), function () {
            $employeeAdvanceId = $this->ledgerPostingService->automatedAccountId(AutomatedAccountService::EMPLOYEE_ADVANCES);

            $accounts = ChartOfAccount::query()
                ->ofType(AccountType::ASSET)
                ->active()
                ->approved()
                ->where('is_transaction', true)
                ->whereDoesntHave('children')
                ->where('is_closed', false)
                ->when($employeeAdvanceId, fn ($query) => $query->whereNot('id', $employeeAdvanceId))
                ->with('accountType:id,name')
                ->orderBy('account_number')
                ->orderBy('name')
                ->get(['id', 'account_number', 'name', 'account_type_id', 'parent_id', 'is_transaction', 'is_closed', 'active_status', 'approved_at']);

            return $this->mapOptionAccounts($this->withAncestorGroups($accounts))->all();
        });

        return collect($options);
    }

    /**
     * The direct children of one level of the chart, so a picker can load
     * the hierarchy one level at a time: the top-level accounts of an account
     * type, or the open accounts under a parent account. Includes balances,
     * so it is also invalidated by ledger postings.
     *
     * @return Collection<int, array{id: int, account_type_id: int, parent_id: ?int, account_number: ?string, name: string, is_transaction: bool, has_children: bool, balance: float, opening_balance: float}>
     */
    public function childrenOptions(?int $parentId = null, int $accountTypeId = 0): Collection
    {
        $cacheKey = CacheVersion::keyFor(
            CacheVersion::CHART_OF_ACCOUNTS,
            'children:'.CacheVersion::current(CacheVersion::LEDGER).':'.CacheVersion::current(CacheVersion::ACCOUNT_TYPES).':'.($parentId ?? 'root').':'.$accountTypeId,
        );

        $options = Cache::remember($cacheKey, now()->addHour(), fn () => ChartOfAccount::query()
            ->when(
                $parentId,
                fn ($query) => $query->where('parent_id', $parentId),
                fn ($query) => $query->whereNull('parent_id')->where('account_type_id', $accountTypeId),
            )
            ->active()
            ->where('is_closed', false)
            ->with('accountType:id,normal_balance')
            ->withExists('children as has_children')
            ->withLedgerTotals()
            ->orderBy('account_number')
            ->orderBy('name')
            ->get(['id', 'account_type_id', 'parent_id', 'account_number', 'name', 'opening_balance', 'is_transaction'])
            ->map(fn (ChartOfAccount $account) => [
                'id' => $account->id,
                'account_type_id' => $account->account_type_id,
                'parent_id' => $account->parent_id,
                'account_number' => $account->account_number,
                'name' => $account->name,
                'is_transaction' => (bool) $account->is_transaction,
                'has_children' => (bool) $account->has_children,
                'balance' => $account->balance,
                'opening_balance' => (float) $account->opening_balance,
            ])
            ->all());

        return collect($options);
    }

    /**
     * Add every ancestor of the given accounts so a dropdown can render the
     * parent/child hierarchy, ordered by type, account number and name.
     *
     * @param  Collection<int, ChartOfAccount>  $accounts
     * @return Collection<int, ChartOfAccount>
     */
    private function withAncestorGroups(Collection $accounts): Collection
    {
        if ($accounts->isEmpty()) {
            return $accounts;
        }

        $all = ChartOfAccount::query()
            ->with('accountType:id,name')
            ->get(['id', 'account_number', 'name', 'account_type_id', 'parent_id', 'is_transaction', 'is_closed', 'active_status', 'approved_at'])
            ->keyBy('id');

        $included = $accounts->keyBy('id');

        foreach ($accounts as $account) {
            $parentId = $account->parent_id;
            $seen = [];

            while ($parentId && ! isset($seen[$parentId])) {
                $seen[$parentId] = true;
                $parent = $all->get($parentId);

                if (! $parent) {
                    break;
                }

                $included->put($parent->id, $parent);
                $parentId = $parent->parent_id;
            }
        }

        return $included->values()
            ->sortBy(fn (ChartOfAccount $account) => [
                $account->account_type_id,
                $account->account_number ?? '',
                $account->name,
            ])
            ->values();
    }

    /**
     * Shape the accounts for a dropdown, adding hierarchy metadata.
     *
     * @param  Collection<int, ChartOfAccount>  $accounts
     * @return Collection<int, array{id: int, account_number: ?string, name: string, account_type_id: int, account_type: ?string, parent_id: ?int, sibling_level: int, is_transaction: bool, is_closed: bool, has_children: bool, is_selectable: bool}>
     */
    private function mapOptionAccounts(Collection $accounts): Collection
    {
        $parentMap = ChartOfAccount::withTrashed()->pluck('parent_id', 'id');
        $parentsWithChildren = ChartOfAccount::query()
            ->whereNotNull('parent_id')
            ->distinct()
            ->pluck('parent_id')
            ->flip();

        $depths = [];
        $depthOf = function (int $id) use (&$depths, $parentMap): int {
            if (array_key_exists($id, $depths)) {
                return $depths[$id];
            }

            $depth = 0;
            $current = $id;
            $seen = [];

            while (($parentId = $parentMap->get($current)) && $parentMap->has($parentId) && ! isset($seen[$parentId])) {
                $seen[$parentId] = true;
                $depth++;
                $current = (int) $parentId;
            }

            return $depths[$id] = $depth;
        };

        return $accounts->map(function (ChartOfAccount $account) use ($depthOf, $parentsWithChildren) {
            $hasChildren = $parentsWithChildren->has($account->id);
            $isSelectable = $account->is_transaction && $account->active_status && ! $account->is_closed && ! $hasChildren;

            return [
                'id' => $account->id,
                'account_number' => $account->account_number,
                'name' => $account->name,
                'account_type_id' => $account->account_type_id,
                'account_type' => $account->accountType?->name,
                'parent_id' => $account->parent_id,
                'sibling_level' => $depthOf((int) $account->id),
                'is_transaction' => (bool) $account->is_transaction,
                'is_closed' => (bool) $account->is_closed,
                'has_children' => $hasChildren,
                'is_selectable' => $isSelectable,
            ];
        })->values();
    }

    /**
     * The chart of accounts narrowed by the listing filters, ordered by type,
     * then account number, then name.
     *
     * @return Builder<ChartOfAccount>
     */
    private function filtered(
        ?string $search,
        ?int $accountTypeId,
        ?int $parentId,
        ?bool $active,
        ?bool $transactionOnly,
        ?bool $closed,
        ?bool $approved,
    ): Builder {
        return ChartOfAccount::query()
            ->when($search, fn ($query) => $query->search($search))
            ->when($accountTypeId, fn ($query) => $query->ofType($accountTypeId))
            ->when($parentId, fn ($query) => $query->where('parent_id', $parentId))
            ->when(! is_null($active), fn ($query) => $query->where('active_status', $active))
            ->when(! is_null($transactionOnly), fn ($query) => $query->where('is_transaction', $transactionOnly))
            // A parent with children is a group header and is never selectable
            // for postings, even if its transaction flag is stale.
            ->when($transactionOnly === true, fn ($query) => $query->whereDoesntHave('children'))
            ->when(! is_null($closed), fn ($query) => $query->where('is_closed', $closed))
            ->approvalStatus($approved)
            ->orderBy('account_type_id')
            ->orderBy('account_number')
            ->orderBy('name');
    }

    public function find(ChartOfAccount $account): ChartOfAccount
    {
        return $account->load(['accountType:id,name,normal_balance', 'parent:id,name'])
            ->loadSum('journalLines', 'debit')
            ->loadSum('journalLines', 'credit')
            ->loadExists('children as has_children');
    }

    /**
     * Create an account. A positive opening balance is posted as a balanced
     * journal entry against Owner Capital (3110) (see postOpeningBalance()).
     *
     * @param  array{name: string, account_number?: ?string, account_type_id?: ?int, parent_id?: ?int, opening_date?: ?string, opening_balance?: ?float, is_transaction?: ?bool, active_status?: ?bool}  $data
     */
    public function create(array $data): ChartOfAccount
    {
        return DB::transaction(function () use ($data) {
            $parent = isset($data['parent_id'])
                ? ChartOfAccount::query()->lockForUpdate()->find($data['parent_id'])
                : null;

            $account = ChartOfAccount::create([
                ...$data,
                'account_type_id' => $parent?->account_type_id ?? $data['account_type_id'],
                'opening_date' => $data['opening_date'] ?? today()->toDateString(),
                'opening_balance' => $data['opening_balance'] ?? 0,
                'is_transaction' => $data['is_transaction'] ?? false,
                'active_status' => $data['active_status'] ?? true,
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]);

            if ($parent) {
                $this->transferActivityToChild($parent, $account);
            }

            return $this->find($account->refresh());
        });
    }

    /**
     * Any change sends the account back for approval, and its opening
     * balance entry is taken off the ledger until it is approved again (when
     * it is posted with the account's current opening date).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(ChartOfAccount $account, array $data): ChartOfAccount
    {
        return DB::transaction(function () use ($account, $data) {
            $account = ChartOfAccount::query()->lockForUpdate()->findOrFail($account->id);

            $oldParentId = $account->parent_id;
            $newParentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $oldParentId;
            // Automated accounts are system-managed: they must stay approved
            // and postable, so an edit does not send them back for approval.
            $isAutomated = $this->ledgerPostingService->isAutomatedAccount($account);

            $this->ensureUpdateKeepsHierarchyRules($account, $data);

            $newParent = null;
            if ($newParentId && (int) $newParentId !== (int) $oldParentId) {
                $newParent = ChartOfAccount::query()->lockForUpdate()->find($newParentId);
            }

            if ($newParent && $newParent->hasLedgerActivity()) {
                $willBeTransaction = array_key_exists('is_transaction', $data)
                    ? (bool) $data['is_transaction']
                    : $account->is_transaction;

                if (! $willBeTransaction || $account->children()->exists()) {
                    throw ValidationException::withMessages([
                        'parent_id' => __('This parent holds a balance or ledger history and can only transfer it to a transaction account with no children.'),
                    ]);
                }

                if ((float) $newParent->opening_balance > 0 && (float) $account->opening_balance > 0) {
                    throw ValidationException::withMessages([
                        'parent_id' => __('Both the parent and this account carry an opening balance; resolve them before moving.'),
                    ]);
                }
            }

            $account->fill($data);

            if ($account->isDirty()) {
                if (! $isAutomated) {
                    $account->resetApproval();
                    $this->ledgerPostingService->reverse($account);
                } elseif ($account->isDirty('opening_date')) {
                    // The opening-balance entry is dated by opening_date, so it
                    // is re-posted below when the date changes.
                    $this->ledgerPostingService->reverse($account);
                }
            }

            $account->updated_by = Auth::id();
            $account->save();

            if ($newParent) {
                $this->transferActivityToChild($newParent, $account);
            }

            if ($isAutomated && $account->wasChanged('opening_date')) {
                $this->approveAutomatedAccount($account);
            }

            return $this->find($account->refresh());
        });
    }

    /**
     * Refuse edits that would let a parent account receive entries or turn a
     * balance-holding transaction account into a group header.
     *
     * @param  array<string, mixed>  $data
     */
    private function ensureUpdateKeepsHierarchyRules(ChartOfAccount $account, array $data): void
    {
        if ($this->ledgerPostingService->isAutomatedAccount($account)) {
            $message = __('This account is used by automatic postings. Change the default account from Automated Accounts before disabling it.');

            if (array_key_exists('is_transaction', $data) && ! (bool) $data['is_transaction']) {
                throw ValidationException::withMessages(['is_transaction' => $message]);
            }

            if (array_key_exists('is_closed', $data) && (bool) $data['is_closed']) {
                throw ValidationException::withMessages(['is_closed' => $message]);
            }

            if (array_key_exists('active_status', $data) && ! (bool) $data['active_status']) {
                throw ValidationException::withMessages(['active_status' => $message]);
            }
        }

        if (! array_key_exists('is_transaction', $data)) {
            return;
        }

        $newValue = (bool) $data['is_transaction'];

        if ($newValue && $account->children()->exists()) {
            throw ValidationException::withMessages([
                'is_transaction' => __('An account with child accounts must be a group account and cannot receive transactions.'),
            ]);
        }

        if (! $newValue && $account->is_transaction && $account->hasLedgerActivity()) {
            throw ValidationException::withMessages([
                'is_transaction' => __('An account with a balance or posted entries cannot become a group account. Create a child account to transfer its balance first.'),
            ]);
        }
    }

    /**
     * Turn the parent into a group header and move everything still sitting
     * on it (journal lines, opening-balance entry, document references and
     * opening balance) to the child, so the parent holds no balance and is
     * never selectable for postings again.
     */
    private function transferActivityToChild(ChartOfAccount $parent, ChartOfAccount $child): void
    {
        $parent = ChartOfAccount::query()->lockForUpdate()->findOrFail($parent->id);
        $child = ChartOfAccount::query()->lockForUpdate()->findOrFail($child->id);

        $automatedKey = $parent->automated_key;

        if ($automatedKey && (! $child->is_transaction || $child->children()->exists())) {
            throw ValidationException::withMessages([
                'is_transaction' => __('A child of an automated account must be a transaction account.'),
            ]);
        }

        if ($automatedKey && $child->automated_key && $child->automated_key !== $automatedKey) {
            throw ValidationException::withMessages([
                'parent_id' => __('An automated account cannot be moved under another automated account.'),
            ]);
        }

        if ($parent->hasLedgerActivity()) {
            if (! $child->is_transaction || $child->children()->exists()) {
                throw ValidationException::withMessages([
                    'is_transaction' => __('The parent account holds a balance or ledger history, so the child must be a transaction account with no children to receive it.'),
                ]);
            }

            if ((float) $parent->opening_balance > 0 && (float) $child->opening_balance > 0) {
                throw ValidationException::withMessages([
                    'opening_balance' => __('The new child inherits the parent\'s opening balance; leave the opening balance at 0.'),
                ]);
            }

            AccountTransactionDetail::query()
                ->where('chart_of_account_id', $parent->id)
                ->update(['chart_of_account_id' => $child->id]);

            AccountTransaction::query()
                ->where('source_type', ChartOfAccount::class)
                ->where('source_id', $parent->id)
                ->update(['source_id' => $child->id]);

            foreach (ChartOfAccount::DOCUMENT_ACCOUNT_COLUMNS as $table => $columns) {
                foreach ($columns as $column) {
                    DB::table($table)->where($column, $parent->id)->update([$column => $child->id]);
                }
            }

            // The bulk detail update above bypasses model events.
            CacheVersion::bump(CacheVersion::LEDGER);

            if ((float) $parent->opening_balance > 0) {
                $child->forceFill([
                    'opening_balance' => $parent->opening_balance,
                    'updated_by' => Auth::id(),
                ])->save();
            }
        }

        $parent->forceFill([
            'is_transaction' => false,
            'opening_balance' => 0,
            'automated_key' => $automatedKey ? null : $parent->automated_key,
            'updated_by' => Auth::id(),
        ])->save();

        if ($automatedKey) {
            $child->forceFill([
                'automated_key' => $automatedKey,
                'updated_by' => Auth::id(),
            ])->save();

            $this->approveAutomatedAccount($child);
        }
    }

    /**
     * An automated account must always be approved and postable, because
     * automatic postings resolve it directly without an approval check. A
     * child that inherits the automated key is therefore approved right away
     * and its opening balance is posted if no entry covers it yet.
     */
    private function approveAutomatedAccount(ChartOfAccount $account): void
    {
        if (! $account->isApproved()) {
            $this->approvalService->approve($account);
        }

        if (! $this->ledgerPostingService->activeEntryFor($account)) {
            $this->postOpeningBalance($account);
        }
    }

    /**
     * Approve the account and post its opening balance.
     */
    public function approve(ChartOfAccount $account): ChartOfAccount
    {
        return DB::transaction(function () use ($account) {
            $this->approvalService->approve($account);

            if (! $this->ledgerPostingService->activeEntryFor($account)) {
                $this->postOpeningBalance($account);
            }

            return $this->find($account);
        });
    }

    /**
     * Suggests the next child account number under a parent, e.g. `1000.3`
     * for the third child of account `1000`, skipping numbers already taken.
     */
    public function nextChildAccountNumber(ChartOfAccount $parent): string
    {
        $sequence = ChartOfAccount::withTrashed()->where('parent_id', $parent->id)->count() + 1;

        do {
            $accountNumber = $parent->account_number ? "{$parent->account_number}.{$sequence}" : (string) $sequence;
            $sequence++;
        } while (ChartOfAccount::withTrashed()->where('account_number', $accountNumber)->exists());

        return $accountNumber;
    }

    /**
     * An account whose only journal lines are its own opening balance can
     * be deleted; that entry is cancelled by a reversal entry so equity and
     * the trial balance stay correct.
     */
    public function delete(ChartOfAccount $account): void
    {
        if ($this->ledgerPostingService->isAutomatedAccount($account)) {
            throw ValidationException::withMessages([
                'account' => __('This account is used by automatic postings and cannot be deleted.'),
            ]);
        }

        DB::transaction(function () use ($account) {
            $this->ledgerPostingService->postReversal($account, 'reverse deleted Ledger account');
            $account->delete();
        });
    }

    /**
     * Post the opening balance on the account's normal side against the
     * Owner Capital account (3110), which serves as opening balance equity:
     *
     * - assets and expenses (normal debit): debit the account, credit Capital
     * - liabilities, equity and revenue (normal credit): debit Capital, credit the account
     *
     * Skipped when the Capital account has not been seeded, when the account
     * is Capital itself, or when the account is not a transaction ledger
     * account (mother/group accounts cannot hold entries).
     */
    private function postOpeningBalance(ChartOfAccount $account): void
    {
        $amount = (float) $account->opening_balance;
        $capital = $this->ledgerPostingService->automatedAccount(AutomatedAccountService::OWNER_CAPITAL);

        if ($amount <= 0 || ! $capital || $capital->is($account) || ! $account->is_transaction || $account->children()->exists()) {
            return;
        }

        $accountLine = ['account_id' => $account->id];
        $capitalLine = ['account_id' => $capital->id];

        if (AccountType::find($account->account_type_id)->increasesOnDebit()) {
            $accountLine += ['debit' => $amount, 'particular' => "{$amount} amt dr from {$account->name}"];
            $capitalLine += ['credit' => $amount, 'particular' => "{$amount} amt cr from {$capital->name}"];
        } else {
            $accountLine += ['credit' => $amount, 'particular' => "{$amount} amt cr from {$account->name}"];
            $capitalLine += ['debit' => $amount, 'particular' => "{$amount} amt dr from {$capital->name}"];
        }

        $this->ledgerPostingService->post($account, [
            'date' => $account->opening_date->toDateString(),
            'general_particular' => 'Initial Ledger account setup',
        ], [$accountLine, $capitalLine]);
    }
}
