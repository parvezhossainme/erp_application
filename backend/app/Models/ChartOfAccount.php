<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\RecordsDeleter;
use App\Support\CacheVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class ChartOfAccount extends Model
{
    use Approvable, HasFactory, RecordsDeleter, SoftDeletes;

    /**
     * Every document table and column that stores an account id. Used to
     * check whether an account is still referenced and to move those
     * references to the child when a parent account is split.
     *
     * @var array<string, array<int, string>>
     */
    public const DOCUMENT_ACCOUNT_COLUMNS = [
        'sales' => ['debit_account_id', 'credit_account_id'],
        'purchases' => ['debit_account_id', 'credit_account_id'],
        'customer_transactions' => ['payment_account_id'],
        'supplier_transactions' => ['payment_account_id', 'offset_account_id'],
        'supplier_payments' => ['payment_account_id', 'debit_account_id'],
        'fund_transfers' => ['credit_account_id', 'debit_account_id'],
        'cash_withdraws' => ['credit_account_id', 'debit_account_id'],
        'employee_advances' => ['payment_account_id'],
        'employee_advance_recoveries' => ['payment_account_id'],
        'salary_payments' => ['payment_account_id'],
        'suppliers' => ['opening_balance_account_id'],
        'income_expense_transactions' => ['income_expense_account_id', 'payment_account_id'],
    ];

    protected $guarded = [];

    protected static function booted(): void
    {
        $invalidate = function () {
            CacheVersion::bump(CacheVersion::CHART_OF_ACCOUNTS);
            CacheVersion::bump(CacheVersion::AUTOMATED_ACCOUNTS);
        };

        static::saved($invalidate);
        static::deleted($invalidate);
        static::restored($invalidate);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opening_date' => 'date',
            'opening_balance' => 'decimal:2',
            'active_status' => 'boolean',
            'is_transaction' => 'boolean',
            'is_predefined' => 'boolean',
            'is_closed' => 'boolean',
        ];
    }

    public function accountType(): BelongsTo
    {
        return $this->belongsTo(AccountType::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Depth in the chart: 0 for a top-level account, its parent's depth + 1
     * otherwise, found by walking up the parents.
     */
    protected function siblingLevel(): Attribute
    {
        return Attribute::get(function () {
            if (array_key_exists('sibling_level', $this->attributes) && $this->attributes['sibling_level'] !== null) {
                return (int) $this->attributes['sibling_level'];
            }

            $level = 0;
            $parentId = $this->parent_id;
            $seen = [];

            while ($parentId && ! isset($seen[$parentId])) {
                $seen[$parentId] = true;
                $level++;
                $parentId = self::withTrashed()->whereKey($parentId)->value('parent_id');
            }

            return $level;
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Entries where this account is the income/expense category side.
     */
    public function categoryEntries(): HasMany
    {
        return $this->hasMany(IncomeExpenseTransaction::class, 'income_expense_account_id');
    }

    /**
     * Entries where this account is the payment (asset) side.
     */
    public function paymentEntries(): HasMany
    {
        return $this->hasMany(IncomeExpenseTransaction::class, 'payment_account_id');
    }

    /**
     * The journal lines posted to this account.
     */
    public function journalLines(): HasMany
    {
        return $this->hasMany(AccountTransactionDetail::class);
    }

    /**
     * Preload the debit and credit totals the balance is computed from, so
     * listing many accounts does not query each one's lines separately.
     */
    public function scopeWithLedgerTotals(Builder $query): Builder
    {
        return $query->withSum('journalLines', 'debit')->withSum('journalLines', 'credit');
    }

    /**
     * The account's balance, summed from its journal lines as the payroll
     * module's ledger reports do. Signed by the account type's normal
     * balance: a positive value means the balance sits on the account's
     * normal side (debit for assets and expenses, credit for the rest).
     */
    protected function balance(): Attribute
    {
        return Attribute::get(function (): float {
            if (array_key_exists('journal_lines_sum_debit', $this->attributes)) {
                $debit = (float) $this->attributes['journal_lines_sum_debit'];
                $credit = (float) $this->attributes['journal_lines_sum_credit'];
            } else {
                $debit = (float) $this->journalLines()->sum('debit');
                $credit = (float) $this->journalLines()->sum('credit');
            }

            $net = round($debit - $credit, 2);

            // A relation loaded with only some columns would lack normal_balance.
            $accountType = isset($this->accountType->normal_balance) ? $this->accountType : AccountType::find($this->account_type_id);

            return $accountType->increasesOnDebit() ? $net : -$net;
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active_status', true);
    }

    public function scopeOfType(Builder $query, int $accountTypeId): Builder
    {
        return $query->where('account_type_id', $accountTypeId);
    }

    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $query->where(function (Builder $query) use ($search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('account_number', 'like', "%{$search}%")
                ->orWhereHas('accountType', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"));
        });
    }

    /**
     * Entries can only be posted to an open, active leaf transaction account;
     * an account with children is a group header and exists purely to roll
     * its children up, even if its transaction flag is stale.
     */
    public function canReceiveEntries(): bool
    {
        return $this->is_transaction
            && $this->active_status
            && ! $this->is_closed
            && ! $this->children()->exists();
    }

    /**
     * Whether the account still has anything that must be moved when it is
     * turned into a group header: journal lines, an opening balance, or a
     * document/entry that references it.
     */
    public function hasLedgerActivity(): bool
    {
        return $this->journalLines()->exists()
            || (float) $this->opening_balance > 0
            || $this->categoryEntries()->exists()
            || $this->paymentEntries()->exists()
            || $this->isReferencedByDocuments();
    }

    /**
     * Every account below this one, used to stop an account being moved
     * underneath its own descendant.
     *
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        $ids = [];
        $frontier = [$this->id];

        while ($frontier !== []) {
            $frontier = self::query()->whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }

    /**
     * An account can only be removed once it is not predefined, has no child
     * accounts, no journal lines other than its own opening balance entry
     * (which deleting reverses), and no entry or document references it from
     * either side, otherwise deleting it would silently erase accounting
     * records or leave pending documents pointing at a deleted account.
     */
    public function canBeDeleted(): bool
    {
        return ! $this->is_predefined
            && ! $this->children()->exists()
            && ! $this->journalLines()->whereDoesntHave('transaction', fn (Builder $query) => $query->whereMorphedTo('source', $this))->exists()
            && ! $this->categoryEntries()->exists()
            && ! $this->paymentEntries()->exists()
            && ! $this->isReferencedByDocuments();
    }

    /**
     * Whether a document or transaction still stores this account id. Soft
     * deletes do not trigger the database restrict constraints, so the
     * application must check these references itself.
     */
    public function isReferencedByDocuments(): bool
    {
        foreach (self::DOCUMENT_ACCOUNT_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (DB::table($table)->where($column, $this->id)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
