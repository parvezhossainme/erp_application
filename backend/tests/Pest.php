<?php

use App\Models\AccountTransaction;
use App\Models\AccountTransactionDetail;
use App\Models\CashWithdraw;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\FundTransfer;
use App\Models\IncomeExpenseTransaction;
use App\Models\InventoryStock;
use App\Models\InventoryWarehouse;
use App\Models\ItemName;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AccountReportService;
use App\Services\ApprovalService;
use App\Services\CashWithdrawService;
use App\Services\ChartOfAccountService;
use App\Services\CustomerService;
use App\Services\FundTransferService;
use App\Services\IncomeExpenseTransactionService;
use App\Services\LedgerPostingService;
use App\Services\PurchaseService;
use App\Services\SaleService;
use App\Services\SupplierPaymentService;
use App\Services\SupplierService;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Create a user with the "Super Admin" role, which bypasses every permission
 * check via the Gate::before hook in AppServiceProvider. Shared across
 * feature tests that need an authenticated, fully-privileged actor.
 */
function adminUser(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('Super Admin', 'web'));

    return $user;
}

/**
 * Seed the predefined chart of accounts (idempotent) and return the Cash in
 * Hand account id, for tests that pay money from or into a cash account.
 */
function cashInHandAccountId(): int
{
    (new ChartOfAccountSeeder)->run();

    return ChartOfAccount::query()->where('account_number', '1110')->value('id');
}

/**
 * Debits minus credits posted to an account, from its journal lines.
 */
function ledgerBalance(string $accountNumber): float
{
    $lines = AccountTransactionDetail::query()
        ->whereHas('account', fn ($query) => $query->where('account_number', $accountNumber));

    return round((float) (clone $lines)->sum('debit') - (float) $lines->sum('credit'), 2);
}

/**
 * How many journal entries are currently active (not reversed).
 */
function activeEntryCount(): int
{
    return AccountTransaction::query()
        ->whereNull('reversal_of_id')
        ->whereDoesntHave('reversal')
        ->count();
}

/**
 * The active (not reversed) journal entry a record currently has on the books.
 */
function activeLedgerEntry(Model $source): ?AccountTransaction
{
    return app(LedgerPostingService::class)->activeEntryFor($source)?->load('details.account');
}

/**
 * The active entry's lines keyed by account number, as [debit, credit].
 *
 * @return array<string, array{0: float, 1: float}>
 */
function activeLedgerLines(Model $source): array
{
    $entry = activeLedgerEntry($source);

    if (! $entry) {
        return [];
    }

    return $entry->details->mapWithKeys(fn (AccountTransactionDetail $line): array => [
        $line->account->account_number => [round((float) $line->debit, 2), round((float) $line->credit, 2)],
    ])->all();
}

/**
 * Assert a record has an active, balanced journal entry with exactly these
 * account-number lines.
 *
 * @param  array<string, array{0: float|int, 1: float|int}>  $expected
 */
function assertActiveEntryLines(Model $source, array $expected): void
{
    $entry = activeLedgerEntry($source);

    expect($entry)->not->toBeNull()
        ->and(round((float) $entry->details->sum('debit'), 2))->toBe(round((float) $entry->details->sum('credit'), 2));

    $normalized = array_map(
        fn (array $pair): array => [round((float) $pair[0], 2), round((float) $pair[1], 2)],
        $expected,
    );

    expect(activeLedgerLines($source))->toEqual($normalized);
}

/**
 * The trial balance over all dates has equal debit and credit totals.
 */
function assertTrialBalanceBalanced(): void
{
    $trial = app(AccountReportService::class)->trialBalance('2000-01-01', '2100-01-01', 'as_of_date');

    expect(round($trial['total_debit'], 2))->toBe(round($trial['total_credit'], 2));
}

/**
 * The ledger audit finds no unbalanced entries, invalid lines, duplicate
 * active postings or unposted opening balances.
 */
function assertLedgerAuditClean(): void
{
    expect(Artisan::call('ledger:audit'))->toBe(0);
}

/**
 * Approve every pending record of the given approvable models (all of them
 * when none are given) the way the approve endpoints do, so records created
 * through the API reach the ledger. Approves as the signed-in user.
 *
 * @param  class-string<Model>  ...$modelClasses
 */
function approvePending(string ...$modelClasses): void
{
    $approvers = [
        Customer::class => fn (Customer $record) => app(CustomerService::class)->approve($record),
        Supplier::class => fn (Supplier $record) => app(SupplierService::class)->approve($record),
        ChartOfAccount::class => fn (ChartOfAccount $record) => app(ChartOfAccountService::class)->approve($record),
        WorkOrder::class => fn (WorkOrder $record) => app(ApprovalService::class)->approve($record),
        Sale::class => fn (Sale $record) => app(SaleService::class)->approve($record),
        Purchase::class => fn (Purchase $record) => app(PurchaseService::class)->approve($record),
        IncomeExpenseTransaction::class => fn (IncomeExpenseTransaction $record) => app(IncomeExpenseTransactionService::class)->approve($record),
        FundTransfer::class => fn (FundTransfer $record) => app(FundTransferService::class)->approve($record),
        SupplierPayment::class => fn (SupplierPayment $record) => app(SupplierPaymentService::class)->approve($record),
        CashWithdraw::class => fn (CashWithdraw $record) => app(CashWithdrawService::class)->approve($record),
    ];

    foreach ($modelClasses ?: array_keys($approvers) as $modelClass) {
        $modelClass::query()->pendingApproval()->orderBy('id')->get()->each($approvers[$modelClass]);
    }
}

/**
 * Creates an approved purchase order for one item.
 */
function approvedPurchaseOrder(User $actor, ItemName $item, float $quantity): PurchaseOrder
{
    $orderId = test()->actingAs($actor, 'sanctum')
        ->postJson('/api/asset/purchase-orders', [
            'supplier_id' => Supplier::factory()->create()->id,
            'purchase_date' => '2026-10-12',
            'items' => [['item_id' => $item->item_id, 'quantity' => $quantity, 'unit_price' => 1000]],
        ])
        ->assertCreated()
        ->json('data.id');

    test()->actingAs($actor, 'sanctum')
        ->postJson("/api/asset/purchase-orders/{$orderId}/approve")
        ->assertOk();

    return PurchaseOrder::with('items')->findOrFail($orderId);
}

/**
 * Receives the given quantity (or the given serial numbers) of an item into a store.
 *
 * @param  array<int, string>  $serials
 */
function receiveIntoStore(User $actor, InventoryWarehouse $store, ItemName $item, float $quantity, array $serials = []): PurchaseOrder
{
    $order = approvedPurchaseOrder($actor, $item, $quantity);

    test()->actingAs($actor, 'sanctum')
        ->postJson("/api/asset/purchase-orders/{$order->id}/receive", [
            'warehouse_id' => $store->id,
            'items' => [[
                'purchase_order_item_id' => $order->items->first()->id,
                'quantity' => $quantity,
                'serials' => array_map(fn (string $serial) => ['serial_number' => $serial], $serials),
            ]],
        ])
        ->assertCreated();

    return $order->fresh('items');
}

/**
 * The quantity of an item currently held in a store.
 */
function stockOf(InventoryWarehouse $store, ItemName $item): float
{
    return (float) InventoryStock::query()
        ->where('warehouse_id', $store->id)
        ->where('item_id', $item->item_id)
        ->value('quantity');
}
