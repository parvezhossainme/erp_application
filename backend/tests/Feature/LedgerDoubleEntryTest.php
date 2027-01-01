<?php

use App\Models\AccountType;
use App\Models\CashWithdraw;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\CustomerTransaction;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAdvanceRecovery;
use App\Models\EmployeeWork;
use App\Models\FundTransfer;
use App\Models\IncomeExpenseTransaction;
use App\Models\Purchase;
use App\Models\SalaryDetail;
use App\Models\SalaryHistory;
use App\Models\SalaryPayment;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierTransaction;
use Database\Seeders\ChartOfAccountSeeder;

/**
 * An employee with the 44,000 salary and a January 2026 work record.
 */
function ledgerPayrollEmployee(): Employee
{
    $employee = Employee::factory()->create(['joining_date' => '2025-01-01']);
    SalaryDetail::factory()->for($employee)->create(['effective_date' => '2025-01-01']);
    EmployeeWork::factory()->for($employee)->create(['salary_month' => '2026-01-01']);

    return $employee;
}

beforeEach(function () {
    $this->seed(ChartOfAccountSeeder::class);
    $this->actor = adminUser();
    $this->cash = ChartOfAccount::query()->where('account_number', '1110')->firstOrFail();
    $this->bank = ChartOfAccount::query()->where('account_number', '1130')->firstOrFail();
    $this->payable = ChartOfAccount::query()->where('account_number', '2110')->firstOrFail();
    $this->receivable = ChartOfAccount::query()->where('account_number', '1150')->firstOrFail();
});

it('posts customer opening balance, reposts it after edit and reverses it on delete', function () {
    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/customers', ['name' => 'Acme', 'opening_balance' => 500])
        ->assertCreated()
        ->json('data.id');

    $customer = Customer::find($id);
    expect(activeLedgerEntry($customer))->toBeNull();

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/customers/{$id}/approve")->assertOk();
    assertActiveEntryLines($customer->refresh(), ['1150' => [500, 0], '3110' => [0, 500]]);
    expect(ledgerBalance('1150'))->toBe(500.0)
        ->and(ledgerBalance('3110'))->toBe(-500.0);

    $this->actingAs($this->actor, 'sanctum')
        ->putJson("/api/customers/{$id}", ['name' => 'Acme Ltd'])
        ->assertOk();
    expect(activeLedgerEntry($customer->refresh()))->toBeNull()
        ->and(ledgerBalance('1150'))->toBe(0.0)
        ->and(ledgerBalance('3110'))->toBe(0.0);

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/customers/{$id}/approve")->assertOk();
    assertActiveEntryLines($customer->refresh(), ['1150' => [500, 0], '3110' => [0, 500]]);
    expect(ledgerBalance('1150'))->toBe(500.0);

    $this->actingAs($this->actor, 'sanctum')->deleteJson("/api/customers/{$id}")->assertOk();
    expect(ledgerBalance('1150'))->toBe(0.0)
        ->and(ledgerBalance('3110'))->toBe(0.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('posts supplier opening balance against Owner Capital and reposts it after edit', function () {
    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/suppliers', ['name' => 'Vendor', 'supplier_type' => 'goods', 'opening_balance' => 700])
        ->assertCreated()
        ->json('data.id');

    $supplier = Supplier::find($id);
    $this->actingAs($this->actor, 'sanctum')->postJson("/api/suppliers/{$id}/approve")->assertOk();
    assertActiveEntryLines($supplier->refresh(), ['3110' => [700, 0], '2110' => [0, 700]]);

    $this->actingAs($this->actor, 'sanctum')
        ->putJson("/api/suppliers/{$id}", ['name' => 'Vendor Ltd'])
        ->assertOk();
    expect(ledgerBalance('2110'))->toBe(0.0);

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/suppliers/{$id}/approve")->assertOk();
    assertActiveEntryLines($supplier->refresh(), ['3110' => [700, 0], '2110' => [0, 700]]);
    expect(ledgerBalance('2110'))->toBe(-700.0);

    $this->actingAs($this->actor, 'sanctum')->deleteJson("/api/suppliers/{$id}")->assertOk();
    expect(ledgerBalance('3110'))->toBe(0.0)
        ->and(ledgerBalance('2110'))->toBe(0.0)
        ->and(ledgerBalance('1000'))->toBe(0.0);
    assertLedgerAuditClean();
});

it('posts a receivable supplier opening balance and reverses it on delete', function () {
    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/suppliers', [
            'name' => 'Advance Vendor',
            'opening_balance' => 600,
            'opening_balance_type' => 'receivable',
        ])
        ->assertCreated()
        ->json('data.id');

    $supplier = Supplier::find($id);
    $this->actingAs($this->actor, 'sanctum')->postJson("/api/suppliers/{$id}/approve")->assertOk();
    assertActiveEntryLines($supplier->refresh(), ['1150' => [600, 0], '3110' => [0, 600]]);
    expect($supplier->current_balance)->toBe(-600.0)
        ->and(ledgerBalance('1150'))->toBe(600.0)
        ->and(ledgerBalance('3110'))->toBe(-600.0);

    $this->actingAs($this->actor, 'sanctum')
        ->putJson("/api/suppliers/{$id}", ['name' => 'Advance Vendor Ltd'])
        ->assertOk();
    expect(ledgerBalance('1150'))->toBe(0.0);

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/suppliers/{$id}/approve")->assertOk();
    assertActiveEntryLines($supplier->refresh(), ['1150' => [600, 0], '3110' => [0, 600]]);
    expect($supplier->current_balance)->toBe(-600.0)
        ->and(ledgerBalance('1150'))->toBe(600.0);

    $this->actingAs($this->actor, 'sanctum')->deleteJson("/api/suppliers/{$id}")->assertOk();
    expect(ledgerBalance('1150'))->toBe(0.0)
        ->and(ledgerBalance('3110'))->toBe(0.0)
        ->and(ledgerBalance('1000'))->toBe(0.0);
    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('debits the expense account chosen for a service supplier opening balance', function () {
    $rent = ChartOfAccount::query()->where('account_number', '5220')->firstOrFail();

    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/suppliers', [
            'name' => 'Consultant',
            'supplier_type' => 'service',
            'opening_balance' => 300,
            'opening_balance_account_id' => $rent->id,
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/suppliers/{$id}/approve")->assertOk();

    $supplier = Supplier::find($id);
    assertActiveEntryLines($supplier, ['5220' => [300, 0], '2110' => [0, 300]]);
    expect(ledgerBalance('2110'))->toBe(-300.0)
        ->and(ledgerBalance('5220'))->toBe(300.0);
    assertTrialBalanceBalanced();
});

it('posts chart account opening balances on the normal side of each account type', function () {
    $cases = [
        ['number' => '9901', 'type' => AccountType::ASSET, 'normal_debit' => true],
        ['number' => '9902', 'type' => AccountType::EXPENSE, 'normal_debit' => true],
        ['number' => '9903', 'type' => AccountType::LIABILITY, 'normal_debit' => false],
        ['number' => '9904', 'type' => AccountType::OWNER_EQUITY, 'normal_debit' => false],
        ['number' => '9905', 'type' => AccountType::REVENUE, 'normal_debit' => false],
    ];

    foreach ($cases as $case) {
        $id = $this->actingAs($this->actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Opening Test '.$case['number'],
                'account_number' => $case['number'],
                'account_type_id' => $case['type'],
                'is_transaction' => true,
                'opening_balance' => 750,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($this->actor, 'sanctum')->postJson("/api/ledger-accounts/{$id}/approve")->assertOk();

        $account = ChartOfAccount::find($id);
        $expected = $case['normal_debit']
            ? [$case['number'] => [750, 0], '3110' => [0, 750]]
            : ['3110' => [750, 0], $case['number'] => [0, 750]];

        assertActiveEntryLines($account, $expected);
        expect((float) $account->balance)->toBe(750.0);
    }

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('reposts a chart account opening balance at the new opening date after an edit', function () {
    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/ledger-accounts', [
            'name' => 'Opening Account',
            'account_number' => '9910',
            'account_type_id' => AccountType::ASSET,
            'is_transaction' => true,
            'opening_balance' => 20000,
            'opening_date' => '2026-01-01',
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/ledger-accounts/{$id}/approve")->assertOk();
    expect(ledgerBalance('9910'))->toBe(20000.0);

    $this->actingAs($this->actor, 'sanctum')
        ->putJson("/api/ledger-accounts/{$id}", ['name' => 'Opening Account Edited', 'opening_date' => '2026-02-01'])
        ->assertOk();
    expect(activeLedgerEntry(ChartOfAccount::find($id)))->toBeNull()
        ->and(ledgerBalance('9910'))->toBe(0.0);

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/ledger-accounts/{$id}/approve")->assertOk();

    $account = ChartOfAccount::find($id);
    $entry = activeLedgerEntry($account);
    assertActiveEntryLines($account, ['9910' => [20000, 0], '3110' => [0, 20000]]);
    expect($entry->date->toDateString())->toBe('2026-02-01')
        ->and(ledgerBalance('9910'))->toBe(20000.0);

    $this->actingAs($this->actor, 'sanctum')->deleteJson("/api/ledger-accounts/{$id}")->assertOk();
    expect(ledgerBalance('9910'))->toBe(0.0)
        ->and(ledgerBalance('3110'))->toBe(0.0);
    assertLedgerAuditClean();
});

it('posts a sale invoice, replaces it on edit and reverses it on delete', function () {
    $customer = Customer::factory()->create(['opening_balance' => 0]);

    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/sales', [
            'customer_id' => $customer->id,
            'invoice_number' => 'SINV-LED-1',
            'description' => 'Ledger test',
            'issue_date' => today()->toDateString(),
            'items' => [['item_name' => 'Consulting', 'qty' => 10, 'unit_price' => 10, 'discount' => 0, 'vat' => 0]],
        ])
        ->assertCreated()
        ->json('data.id');

    $sale = Sale::find($id);
    expect(activeLedgerEntry($sale))->toBeNull();

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/sales/{$id}/approve")->assertOk();
    assertActiveEntryLines($sale->refresh(), ['1150' => [100, 0], '4110' => [0, 100]]);
    expect(ledgerBalance('1150'))->toBe(100.0)
        ->and(ledgerBalance('4110'))->toBe(-100.0);

    $this->actingAs($this->actor, 'sanctum')
        ->putJson("/api/sales/{$id}", [
            'items' => [['item_name' => 'Consulting', 'qty' => 20, 'unit_price' => 10, 'discount' => 0, 'vat' => 0]],
        ])
        ->assertOk();
    expect(ledgerBalance('1150'))->toBe(0.0)
        ->and(ledgerBalance('4110'))->toBe(0.0);

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/sales/{$id}/approve")->assertOk();
    assertActiveEntryLines($sale->refresh(), ['1150' => [200, 0], '4110' => [0, 200]]);
    expect(ledgerBalance('1150'))->toBe(200.0)
        ->and(ledgerBalance('4110'))->toBe(-200.0);

    $this->actingAs($this->actor, 'sanctum')->deleteJson("/api/sales/{$id}")->assertOk();
    expect(ledgerBalance('1150'))->toBe(0.0)
        ->and(ledgerBalance('4110'))->toBe(0.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('reverses linked payments when deleting a paid sale', function () {
    $customer = Customer::factory()->create(['opening_balance' => 0]);
    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/sales', [
            'customer_id' => $customer->id,
            'invoice_number' => 'SINV-LED-DEL',
            'issue_date' => today()->toDateString(),
            'items' => [['item_name' => 'Consulting', 'qty' => 10, 'unit_price' => 10, 'discount' => 0, 'vat' => 0]],
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/sales/{$id}/approve")->assertOk();
    $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/sales/{$id}/payments", [
            'payment_account_id' => $this->cash->id,
            'amount' => 40,
            'payment_date' => today()->toDateString(),
        ])
        ->assertCreated();

    expect(ledgerBalance('1110'))->toBe(40.0)
        ->and(ledgerBalance('1150'))->toBe(60.0)
        ->and(ledgerBalance('4110'))->toBe(-100.0);

    $this->actingAs($this->actor, 'sanctum')->deleteJson("/api/sales/{$id}")->assertOk();

    expect(ledgerBalance('1110'))->toBe(0.0)
        ->and(ledgerBalance('1150'))->toBe(0.0)
        ->and(ledgerBalance('4110'))->toBe(0.0)
        ->and(CustomerTransaction::query()->where('status', true)->count())->toBe(0)
        ->and((float) $customer->fresh()->current_balance)->toBe(0.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('posts a sale payment as cash debit and receivable credit and reverses it', function () {
    $customer = Customer::factory()->create(['opening_balance' => 0]);
    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/sales', [
            'customer_id' => $customer->id,
            'invoice_number' => 'SINV-LED-2',
            'issue_date' => today()->toDateString(),
            'items' => [['item_name' => 'Consulting', 'qty' => 10, 'unit_price' => 10, 'discount' => 0, 'vat' => 0]],
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/sales/{$id}/approve")->assertOk();
    $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/sales/{$id}/payments", [
            'payment_account_id' => $this->cash->id,
            'amount' => 40,
            'payment_date' => today()->toDateString(),
        ])
        ->assertCreated();

    $payment = CustomerTransaction::query()->where('transaction_type', 'Payment Received')->sole();
    assertActiveEntryLines($payment, ['1110' => [40, 0], '1150' => [0, 40]]);
    expect(ledgerBalance('1110'))->toBe(40.0)
        ->and(ledgerBalance('1150'))->toBe(60.0);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/customers/{$customer->id}/transactions/{$payment->id}")
        ->assertOk();
    expect(ledgerBalance('1110'))->toBe(0.0)
        ->and(ledgerBalance('1150'))->toBe(100.0);

    assertTrialBalanceBalanced();
});

it('debits inventory for an asset purchase and purchases for a non-asset purchase, reversing on edit and delete', function () {
    $supplier = Supplier::factory()->create(['opening_balance' => 0]);

    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/purchases', [
            'supplier_id' => $supplier->id,
            'purchase_type' => 'asset_item',
            'invoice_number' => 'PINV-LED-1',
            'issue_date' => today()->toDateString(),
            'purchase_date' => today()->toDateString(),
            'items' => [['item_name' => 'Paper', 'qty' => 10, 'unit_price' => 10, 'discount' => 0, 'vat' => 0]],
        ])
        ->assertCreated()
        ->json('data.id');

    $purchase = Purchase::find($id);
    $this->actingAs($this->actor, 'sanctum')->postJson("/api/purchases/{$id}/approve")->assertOk();
    assertActiveEntryLines($purchase->refresh(), ['1170' => [100, 0], '2110' => [0, 100]]);
    expect(ledgerBalance('1170'))->toBe(100.0)
        ->and(ledgerBalance('2110'))->toBe(-100.0);

    $this->actingAs($this->actor, 'sanctum')
        ->putJson("/api/purchases/{$id}", ['purchase_type' => 'non_asset_item'])
        ->assertOk();
    expect(ledgerBalance('1170'))->toBe(0.0)
        ->and(ledgerBalance('2110'))->toBe(0.0);

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/purchases/{$id}/approve")->assertOk();
    assertActiveEntryLines($purchase->refresh(), ['5120' => [100, 0], '2110' => [0, 100]]);
    expect(ledgerBalance('5120'))->toBe(100.0)
        ->and(ledgerBalance('2110'))->toBe(-100.0);

    $this->actingAs($this->actor, 'sanctum')->deleteJson("/api/purchases/{$id}")->assertOk();
    expect(ledgerBalance('5120'))->toBe(0.0)
        ->and(ledgerBalance('2110'))->toBe(0.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('reverses linked payments when deleting a paid purchase', function () {
    $supplier = Supplier::factory()->create(['opening_balance' => 0]);
    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/purchases', [
            'supplier_id' => $supplier->id,
            'purchase_type' => 'asset_item',
            'invoice_number' => 'PINV-LED-DEL',
            'issue_date' => today()->toDateString(),
            'purchase_date' => today()->toDateString(),
            'items' => [['item_name' => 'Paper', 'qty' => 10, 'unit_price' => 10, 'discount' => 0, 'vat' => 0]],
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/purchases/{$id}/approve")->assertOk();
    $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/purchases/{$id}/payments", [
            'payment_account_id' => $this->cash->id,
            'amount' => 40,
            'payment_date' => today()->toDateString(),
        ])
        ->assertCreated();

    expect(ledgerBalance('1110'))->toBe(-40.0)
        ->and(ledgerBalance('1170'))->toBe(100.0)
        ->and(ledgerBalance('2110'))->toBe(-60.0);

    $this->actingAs($this->actor, 'sanctum')->deleteJson("/api/purchases/{$id}")->assertOk();

    expect(ledgerBalance('1110'))->toBe(0.0)
        ->and(ledgerBalance('1170'))->toBe(0.0)
        ->and(ledgerBalance('2110'))->toBe(0.0)
        ->and((float) $supplier->fresh()->current_balance)->toBe(0.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('posts a purchase payment as payable debit and cash credit', function () {
    $supplier = Supplier::factory()->create(['opening_balance' => 0]);
    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/purchases', [
            'supplier_id' => $supplier->id,
            'purchase_type' => 'asset_item',
            'invoice_number' => 'PINV-LED-2',
            'issue_date' => today()->toDateString(),
            'purchase_date' => today()->toDateString(),
            'items' => [['item_name' => 'Paper', 'qty' => 10, 'unit_price' => 10, 'discount' => 0, 'vat' => 0]],
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($this->actor, 'sanctum')->postJson("/api/purchases/{$id}/approve")->assertOk();
    $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/purchases/{$id}/payments", [
            'payment_account_id' => $this->cash->id,
            'amount' => 40,
            'payment_date' => today()->toDateString(),
        ])
        ->assertCreated();

    $payment = SupplierPayment::query()->where('purchase_id', $id)->sole();
    assertActiveEntryLines($payment, ['2110' => [40, 0], '1110' => [0, 40]]);
    expect(ledgerBalance('2110'))->toBe(-60.0)
        ->and(ledgerBalance('1110'))->toBe(-40.0);

    assertTrialBalanceBalanced();
});

it('posts a direct supplier payment to the chosen expense and bank charges without touching payables', function () {
    $rent = ChartOfAccount::query()->where('account_number', '5220')->firstOrFail();
    $supplier = Supplier::factory()->create(['opening_balance' => 0]);

    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/accounting/purchase/payment/store', [
            'supplier_id' => $supplier->id,
            'payment_account_id' => $this->cash->id,
            'debit_account_id' => $rent->id,
            'payment_date' => today()->toDateString(),
            'bill_amount' => 1000,
            'bank_charge' => 50,
        ])
        ->assertCreated()
        ->json('data.id');

    approvePending(SupplierPayment::class);
    $payment = SupplierPayment::find($id);
    assertActiveEntryLines($payment, ['5220' => [1000, 0], '5310' => [50, 0], '1110' => [0, 1050]]);
    expect(ledgerBalance('2110'))->toBe(0.0)
        ->and(ledgerBalance('5220'))->toBe(1000.0)
        ->and(ledgerBalance('5310'))->toBe(50.0)
        ->and(ledgerBalance('1110'))->toBe(-1050.0);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/accounting/purchase/payment/{$id}")
        ->assertOk();
    expect(ledgerBalance('5220'))->toBe(0.0)
        ->and(ledgerBalance('5310'))->toBe(0.0)
        ->and(ledgerBalance('1110'))->toBe(0.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('posts manual customer payment received and leaves adjustments off the general ledger', function () {
    $customer = Customer::factory()->create(['opening_balance' => 0]);

    $paymentId = $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/customers/{$customer->id}/transactions", [
            'transaction_type' => 'Payment Received',
            'credit' => 200,
            'payment_account_id' => $this->cash->id,
            'transaction_date' => today()->toDateString(),
        ])
        ->assertCreated()
        ->json('data.id');

    $payment = CustomerTransaction::find($paymentId);
    assertActiveEntryLines($payment, ['1110' => [200, 0], '1150' => [0, 200]]);
    expect(ledgerBalance('1110'))->toBe(200.0)
        ->and(ledgerBalance('1150'))->toBe(-200.0);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/customers/{$customer->id}/transactions/{$paymentId}")
        ->assertOk();
    expect(ledgerBalance('1110'))->toBe(0.0)
        ->and(ledgerBalance('1150'))->toBe(0.0);

    $adjustmentId = $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/customers/{$customer->id}/transactions", [
            'transaction_type' => 'Adjustment',
            'debit' => 300,
            'transaction_date' => today()->toDateString(),
        ])
        ->assertCreated()
        ->json('data.id');

    expect(activeLedgerEntry(CustomerTransaction::find($adjustmentId)))->toBeNull();
    assertLedgerAuditClean();
});

it('posts manual supplier bill payment and manual purchase to the general ledger', function () {
    $supplier = Supplier::factory()->create(['opening_balance' => 0]);

    $paymentId = $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/suppliers/{$supplier->id}/transactions", [
            'transaction_type' => 'Bill Payment',
            'debit' => 200,
            'payment_account_id' => $this->cash->id,
            'transaction_date' => today()->toDateString(),
        ])
        ->assertCreated()
        ->json('data.id');

    $payment = SupplierTransaction::find($paymentId);
    assertActiveEntryLines($payment, ['2110' => [200, 0], '1110' => [0, 200]]);
    expect(ledgerBalance('2110'))->toBe(200.0)
        ->and(ledgerBalance('1110'))->toBe(-200.0);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/suppliers/{$supplier->id}/transactions/{$paymentId}")
        ->assertOk();
    expect(ledgerBalance('2110'))->toBe(0.0)
        ->and(ledgerBalance('1110'))->toBe(0.0);

    $purchaseAdjustmentId = $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/suppliers/{$supplier->id}/transactions", [
            'transaction_type' => 'Purchase',
            'credit' => 300,
            'transaction_date' => today()->toDateString(),
        ])
        ->assertCreated()
        ->json('data.id');

    $purchaseTransaction = SupplierTransaction::find($purchaseAdjustmentId);
    assertActiveEntryLines($purchaseTransaction, ['5120' => [300, 0], '2110' => [0, 300]]);
    expect(ledgerBalance('5120'))->toBe(300.0)
        ->and(ledgerBalance('2110'))->toBe(-300.0);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/suppliers/{$supplier->id}/transactions/{$purchaseAdjustmentId}")
        ->assertOk();
    expect(ledgerBalance('5120'))->toBe(0.0)
        ->and(ledgerBalance('2110'))->toBe(0.0);

    assertLedgerAuditClean();
});

it('posts fund transfer receiver debit, sender credit and bank charge debit, reversing on delete', function () {
    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/accounting/internal-fund-transfer-store', [
            'credit_account_id' => $this->cash->id,
            'debit_account_id' => $this->bank->id,
            'receipt_no' => 'FT-LED-1',
            'transfer_date' => today()->toDateString(),
            'amount' => 500,
            'bank_charge' => 10,
            'vat' => 5,
            'remarks' => 'Ledger test transfer',
        ])
        ->assertCreated()
        ->json('data.id');

    approvePending(FundTransfer::class);
    $transfer = FundTransfer::find($id);
    assertActiveEntryLines($transfer, ['1130' => [500, 0], '5310' => [15, 0], '1110' => [0, 515]]);
    expect(ledgerBalance('1130'))->toBe(500.0)
        ->and(ledgerBalance('5310'))->toBe(15.0)
        ->and(ledgerBalance('1110'))->toBe(-515.0);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/accounting/internal-fund-transfer/{$id}")
        ->assertOk();
    expect(ledgerBalance('1130'))->toBe(0.0)
        ->and(ledgerBalance('5310'))->toBe(0.0)
        ->and(ledgerBalance('1110'))->toBe(0.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('posts cash withdrawal as destination debit and source credit, reversing on delete', function () {
    $employee = Employee::factory()->create();

    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/accounting/cash-withdraws', [
            'credit_account_id' => $this->bank->id,
            'debit_account_id' => $this->cash->id,
            'withdraw_by_emp_id' => $employee->id,
            'withdraw_date' => today()->toDateString(),
            'amount' => 300,
            'purpose' => 'Cash withdrawal to petty cash',
        ])
        ->assertCreated()
        ->json('data.id');

    approvePending(CashWithdraw::class);
    $withdraw = CashWithdraw::find($id);
    assertActiveEntryLines($withdraw, ['1110' => [300, 0], '1130' => [0, 300]]);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/accounting/cash-withdraws/{$id}")
        ->assertOk();
    expect(ledgerBalance('1130'))->toBe(0.0)
        ->and(ledgerBalance('1110'))->toBe(0.0);

    assertLedgerAuditClean();
});

it('posts expense and income with the payment account on the correct side', function () {
    $rent = ChartOfAccount::query()->where('account_number', '5220')->firstOrFail();
    $revenue = ChartOfAccount::query()->where('account_number', '4110')->firstOrFail();

    $expenseId = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/income-expenses', [
            'type' => 'expense',
            'income_expense_account_id' => $rent->id,
            'payment_account_id' => $this->cash->id,
            'amount' => 1000,
            'transaction_date' => today()->toDateString(),
        ])
        ->assertCreated()
        ->json('data.id');

    approvePending(IncomeExpenseTransaction::class);
    $expense = IncomeExpenseTransaction::find($expenseId);
    assertActiveEntryLines($expense, ['5220' => [1000, 0], '1110' => [0, 1000]]);
    expect(ledgerBalance('5220'))->toBe(1000.0)
        ->and(ledgerBalance('1110'))->toBe(-1000.0);

    $this->actingAs($this->actor, 'sanctum')
        ->putJson("/api/income-expenses/{$expenseId}", ['amount' => 600])
        ->assertOk();
    expect(ledgerBalance('5220'))->toBe(0.0);
    approvePending(IncomeExpenseTransaction::class);
    assertActiveEntryLines($expense->refresh(), ['5220' => [600, 0], '1110' => [0, 600]]);
    expect(ledgerBalance('5220'))->toBe(600.0);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/income-expenses/{$expenseId}")
        ->assertOk();
    expect(ledgerBalance('5220'))->toBe(0.0)
        ->and(ledgerBalance('1110'))->toBe(0.0);

    $incomeId = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/income-expenses', [
            'type' => 'income',
            'income_expense_account_id' => $revenue->id,
            'payment_account_id' => $this->cash->id,
            'amount' => 700,
            'transaction_date' => today()->toDateString(),
        ])
        ->assertCreated()
        ->json('data.id');

    approvePending(IncomeExpenseTransaction::class);
    assertActiveEntryLines(IncomeExpenseTransaction::find($incomeId), ['1110' => [700, 0], '4110' => [0, 700]]);
    expect(ledgerBalance('1110'))->toBe(700.0)
        ->and(ledgerBalance('4110'))->toBe(-700.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('posts employee advance, reposts on update and reverses cash recovery and advance deletion', function () {
    $employee = Employee::factory()->create();

    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/hr/employee-advances', [
            'employee_id' => $employee->id,
            'advance_date' => '2026-01-10',
            'payment_account_id' => $this->cash->id,
            'amount' => 9000,
            'installment_count' => 3,
            'deduction_start_month' => '2026-01',
        ])
        ->assertCreated()
        ->json('data.id');

    $advance = EmployeeAdvance::find($id);
    assertActiveEntryLines($advance, ['1191' => [9000, 0], '1110' => [0, 9000]]);
    expect(ledgerBalance('1191'))->toBe(9000.0)
        ->and(ledgerBalance('1110'))->toBe(-9000.0);

    $this->actingAs($this->actor, 'sanctum')
        ->putJson("/api/hr/employee-advances/{$id}", [
            'advance_date' => '2026-01-10',
            'payment_account_id' => $this->cash->id,
            'amount' => 6000,
            'installment_count' => 3,
            'deduction_start_month' => '2026-01',
        ])
        ->assertOk();
    assertActiveEntryLines($advance->refresh(), ['1191' => [6000, 0], '1110' => [0, 6000]]);
    expect(ledgerBalance('1191'))->toBe(6000.0);

    $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/hr/employee-advances/{$id}/recoveries", [
            'amount' => 2500,
            'recovery_date' => '2026-01-05',
            'payment_account_id' => $this->cash->id,
        ])
        ->assertCreated();

    $recovery = EmployeeAdvanceRecovery::sole();
    assertActiveEntryLines($recovery, ['1110' => [2500, 0], '1191' => [0, 2500]]);
    expect(ledgerBalance('1191'))->toBe(3500.0)
        ->and(ledgerBalance('1110'))->toBe(-3500.0);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/hr/advance-recoveries/{$recovery->id}")
        ->assertOk();
    expect(ledgerBalance('1191'))->toBe(6000.0)
        ->and(ledgerBalance('1110'))->toBe(-6000.0);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/hr/employee-advances/{$id}")
        ->assertOk();
    expect(ledgerBalance('1191'))->toBe(0.0)
        ->and(ledgerBalance('1110'))->toBe(0.0);

    assertLedgerAuditClean();
});

it('posts payroll accrual and payment, restores on payment deletion and reverses on cancel', function () {
    $employee = ledgerPayrollEmployee();
    EmployeeAdvance::factory()->for($employee)->create();

    $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/hr/payroll/generate', ['month' => '2026-01'])
        ->assertOk();

    $salary = SalaryHistory::sole();
    $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/hr/salary-histories/approve', ['ids' => [$salary->id]])
        ->assertOk()
        ->assertJsonPath('data.updated', 1);

    $salary->refresh();
    assertActiveEntryLines($salary, ['5210' => [44000, 0], '1191' => [0, 4000], '2120' => [0, 40000]]);
    expect(ledgerBalance('5210'))->toBe(44000.0)
        ->and(ledgerBalance('1191'))->toBe(-4000.0)
        ->and(ledgerBalance('2120'))->toBe(-40000.0);

    $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/hr/salary-histories/pay', [
            'ids' => [$salary->id],
            'payment_account_id' => $this->cash->id,
            'payment_date' => '2026-02-01',
        ])
        ->assertOk();

    $payment = SalaryPayment::sole();
    assertActiveEntryLines($payment, ['2120' => [40000, 0], '1110' => [0, 40000]]);
    expect(ledgerBalance('2120'))->toBe(0.0)
        ->and(ledgerBalance('1110'))->toBe(-40000.0);

    $this->actingAs($this->actor, 'sanctum')
        ->deleteJson("/api/hr/salary-payments/{$payment->id}")
        ->assertOk();
    expect(ledgerBalance('2120'))->toBe(-40000.0)
        ->and(ledgerBalance('1110'))->toBe(0.0);

    $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/hr/salary-histories/{$salary->id}/cancel", ['reason' => 'Wrong entry'])
        ->assertOk();
    expect(ledgerBalance('5210'))->toBe(0.0)
        ->and(ledgerBalance('1191'))->toBe(0.0)
        ->and(ledgerBalance('2120'))->toBe(0.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});
