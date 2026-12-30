<?php

use App\Models\ChartOfAccount;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierTransaction;
use App\Services\PurchaseService;
use App\Services\SupplierPaymentService;
use Database\Seeders\ChartOfAccountSeeder;

describe('index', function () {
    it('lists transactions for a supplier', function () {
        $actor = adminUser();
        $supplier = Supplier::factory()->create();
        SupplierTransaction::factory()->for($supplier)->count(2)->create();

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/suppliers/{$supplier->id}/transactions");

        $response->assertOk()->assertJsonCount(2, 'data.transactions');
    });
});

describe('store', function () {
    it('rejects a transaction with both debit and credit set', function () {
        $actor = adminUser();
        $supplier = Supplier::factory()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Purchase',
                'debit' => 100,
                'credit' => 50,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['debit']]);
    });

    it('rejects a transaction with neither debit nor credit set', function () {
        $actor = adminUser();
        $supplier = Supplier::factory()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Purchase',
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['debit']]);
    });

    it('records a credit (purchase) transaction, posts it to the ledger and increases the supplier balance', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();
        $supplier = Supplier::factory()->create(['opening_balance' => 100]);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Purchase',
                'invoice_no' => 'PUR-1001',
                'credit' => 400,
                'transaction_date' => now()->toDateString(),
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.credit', 400)
            ->assertJsonPath('data.status', true);

        expect($supplier->fresh()->current_balance)->toEqual('500.00')
            ->and(ledgerBalance('5120'))->toBe(400.0)
            ->and(ledgerBalance('2110'))->toBe(-400.0);

        $transaction = SupplierTransaction::find($response->json('data.id'));
        assertActiveEntryLines($transaction, ['5120' => [400, 0], '2110' => [0, 400]]);
        expect($transaction->account_transaction_id)->not->toBeNull();
    });

    it('rejects a purchase transaction entered as a debit', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Purchase',
                'debit' => 200,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['credit']]);
    });

    it('records a debit (bill payment) transaction and decreases the supplier balance', function () {
        $actor = adminUser();
        $supplier = Supplier::factory()->create(['opening_balance' => 500]);
        $this->seed(ChartOfAccountSeeder::class);
        $cash = ChartOfAccount::query()->where('account_number', '1110')->firstOrFail();
        $payable = ChartOfAccount::query()->where('account_number', '2110')->firstOrFail();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Bill Payment',
                'debit' => 200,
                'payment_account_id' => $cash->id,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(201);

        $transaction = $supplier->transactions()->sole();

        expect($supplier->fresh()->current_balance)->toEqual('300.00')
            ->and((float) $cash->fresh()->balance)->toBe(-200.0)
            ->and((float) $payable->fresh()->balance)->toBe(-200.0)
            ->and($transaction->payment_account_id)->toBe($cash->id)
            ->and($transaction->accountTransaction->source->is($transaction))->toBeTrue();
    });
});

describe('bill payment posting', function () {
    beforeEach(function () {
        $this->seed(ChartOfAccountSeeder::class);
        $this->cash = ChartOfAccount::query()->where('account_number', '1110')->firstOrFail();
        $this->payable = ChartOfAccount::query()->where('account_number', '2110')->firstOrFail();
        $this->revenue = ChartOfAccount::query()->where('account_number', '4110')->firstOrFail();
    });

    it('requires a payment account', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Bill Payment',
                'debit' => 200,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['payment_account_id']]);
    });

    it('requires an open cash or bank account', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Bill Payment',
                'debit' => 200,
                'payment_account_id' => $this->revenue->id,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['payment_account_id']]);
    });

    it('rejects a bill payment entered as a credit', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Bill Payment',
                'credit' => 200,
                'payment_account_id' => $this->cash->id,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['debit']]);
    });

    it('reverses the cash and payable posting when the transaction is reversed', function () {
        $supplier = Supplier::factory()->create();
        $transactionId = $this->actingAs(adminUser(), 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Bill Payment',
                'debit' => 200,
                'payment_account_id' => $this->cash->id,
                'transaction_date' => now()->toDateString(),
            ])
            ->json('data.id');

        $this->actingAs(adminUser(), 'sanctum')
            ->deleteJson("/api/suppliers/{$supplier->id}/transactions/{$transactionId}")
            ->assertOk();

        expect((float) $this->cash->fresh()->balance)->toBe(0.0)
            ->and((float) $this->payable->fresh()->balance)->toBe(0.0);
    });

    it('rejects a payment account for a purchase transaction', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Purchase',
                'credit' => 200,
                'payment_account_id' => $this->cash->id,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['payment_account_id']]);
    });
});

describe('purchase posting', function () {
    beforeEach(function () {
        $this->seed(ChartOfAccountSeeder::class);
        $this->expense = ChartOfAccount::query()->where('account_number', '5220')->firstOrFail();
        $this->payable = ChartOfAccount::query()->where('account_number', '2110')->firstOrFail();
        $this->cash = ChartOfAccount::query()->where('account_number', '1110')->firstOrFail();
    });

    it('posts a manual purchase to the chosen debit account and reverses it', function () {
        $supplier = Supplier::factory()->create(['opening_balance' => 0]);

        $id = $this->actingAs(adminUser(), 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Purchase',
                'invoice_no' => 'PUR-2001',
                'credit' => 250,
                'offset_account_id' => $this->expense->id,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(201)
            ->json('data.id');

        $transaction = SupplierTransaction::find($id);
        assertActiveEntryLines($transaction, ['5220' => [250, 0], '2110' => [0, 250]]);
        expect(ledgerBalance('5220'))->toBe(250.0)
            ->and(ledgerBalance('2110'))->toBe(-250.0);

        $this->actingAs(adminUser(), 'sanctum')
            ->deleteJson("/api/suppliers/{$supplier->id}/transactions/{$id}")
            ->assertOk();

        expect(ledgerBalance('5220'))->toBe(0.0)
            ->and(ledgerBalance('2110'))->toBe(0.0)
            ->and($supplier->fresh()->current_balance)->toEqual('0.00');
        assertLedgerAuditClean();
    });

    it('rejects Accounts Payable or a group account as the purchase debit account', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Purchase',
                'credit' => 100,
                'offset_account_id' => $this->payable->id,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['offset_account_id']]);

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Purchase',
                'credit' => 100,
                'offset_account_id' => ChartOfAccount::query()->where('account_number', '5000')->value('id'),
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['offset_account_id']]);
    });

    it('rejects an offset account on a bill payment', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Bill Payment',
                'debit' => 100,
                'payment_account_id' => $this->cash->id,
                'offset_account_id' => $this->expense->id,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['offset_account_id']]);
    });
});

describe('destroy (reverse)', function () {
    it('reverses a transaction and restores the supplier balance', function () {
        $actor = adminUser();
        $supplier = Supplier::factory()->create(['opening_balance' => 100]);
        $transaction = SupplierTransaction::factory()->for($supplier)->create(['debit' => 0, 'credit' => 400]);
        expect($supplier->fresh()->current_balance)->toEqual(500.0);

        $response = $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/suppliers/{$supplier->id}/transactions/{$transaction->id}");

        $response->assertOk()->assertJsonPath('data.status', false);

        expect($supplier->fresh()->current_balance)->toEqual('100.00');
        expect($transaction->fresh()->status)->toBeFalse();
    });

    it('rejects reversing an already-reversed transaction', function () {
        $actor = adminUser();
        $supplier = Supplier::factory()->create();
        $transaction = SupplierTransaction::factory()->for($supplier)->create(['status' => false]);

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/suppliers/{$supplier->id}/transactions/{$transaction->id}")
            ->assertStatus(422);
    });

    it('returns 404 when the transaction does not belong to the supplier', function () {
        $actor = adminUser();
        $supplier = Supplier::factory()->create();
        $otherSupplier = Supplier::factory()->create();
        $transaction = SupplierTransaction::factory()->for($otherSupplier)->create();

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/suppliers/{$supplier->id}/transactions/{$transaction->id}")
            ->assertStatus(404);
    });
});

describe('document-linked transactions', function () {
    beforeEach(function () {
        $this->seed(ChartOfAccountSeeder::class);
        $this->actor = adminUser();
        $this->cash = ChartOfAccount::query()->where('account_number', '1110')->firstOrFail();
    });

    it('rejects reversing a supplier transaction that came from a purchase document', function () {
        $supplier = Supplier::factory()->create(['opening_balance' => 0]);
        $purchase = app(PurchaseService::class)->create([
            'supplier_id' => $supplier->id,
            'purchase_type' => 'non_asset_item',
            'invoice_number' => 'DOC-PUR-001',
            'issue_date' => now()->toDateString(),
            'purchase_date' => now()->toDateString(),
            'items' => [['item_name' => 'Material', 'qty' => 1, 'unit_price' => 300]],
        ]);
        $purchase = app(PurchaseService::class)->approve($purchase);
        $transaction = $purchase->fresh()->ledgerTransaction;
        $payableBefore = ledgerBalance('2110');

        $this->actingAs($this->actor, 'sanctum')
            ->deleteJson("/api/suppliers/{$supplier->id}/transactions/{$transaction->id}")
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['transaction']]);

        expect($transaction->fresh()->status)->toBeTrue()
            ->and($purchase->fresh()->isApproved())->toBeTrue()
            ->and(activeLedgerEntry($purchase->fresh()))->not->toBeNull()
            ->and(ledgerBalance('2110'))->toBe($payableBefore)
            ->and((float) $supplier->fresh()->current_balance)->toBe(300.0);
    });

    it('rejects reversing a supplier transaction that came from a bill payment', function () {
        $supplier = Supplier::factory()->create(['opening_balance' => 0]);
        $payment = app(SupplierPaymentService::class)->create([
            'supplier_id' => $supplier->id,
            'payment_account_id' => $this->cash->id,
            'payment_date' => now()->toDateString(),
            'bill_amount' => 200,
        ]);
        $payment = app(SupplierPaymentService::class)->approve($payment);
        $transaction = $payment->fresh()->ledgerTransaction;
        $payableBefore = ledgerBalance('2110');

        $this->actingAs($this->actor, 'sanctum')
            ->deleteJson("/api/suppliers/{$supplier->id}/transactions/{$transaction->id}")
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['transaction']]);

        expect($transaction->fresh()->status)->toBeTrue()
            ->and(SupplierPayment::find($payment->id))->not->toBeNull()
            ->and(activeLedgerEntry($payment->fresh()))->not->toBeNull()
            ->and(ledgerBalance('2110'))->toBe($payableBefore)
            ->and((float) $supplier->fresh()->current_balance)->toBe(-200.0);
    });

    it('marks manual transactions reversible and document transactions not reversible', function () {
        $supplier = Supplier::factory()->create();

        $manualId = $this->actingAs($this->actor, 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Purchase',
                'credit' => 100,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.reversible', true)
            ->json('data.id');

        $purchase = app(PurchaseService::class)->create([
            'supplier_id' => $supplier->id,
            'purchase_type' => 'non_asset_item',
            'invoice_number' => 'DOC-PUR-002',
            'issue_date' => now()->toDateString(),
            'purchase_date' => now()->toDateString(),
            'items' => [['item_name' => 'Material', 'qty' => 1, 'unit_price' => 50]],
        ]);
        $purchase = app(PurchaseService::class)->approve($purchase);

        $rows = collect($this->actingAs($this->actor, 'sanctum')
            ->getJson("/api/suppliers/{$supplier->id}/transactions")
            ->assertOk()
            ->json('data.transactions'))
            ->keyBy('id');

        expect($rows[$manualId]['reversible'])->toBeTrue()
            ->and($rows[$purchase->fresh()->ledgerTransaction->id]['reversible'])->toBeFalse();
    });

    it('rejects an unknown manual transaction type', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs($this->actor, 'sanctum')
            ->postJson("/api/suppliers/{$supplier->id}/transactions", [
                'transaction_type' => 'Adjustment',
                'credit' => 100,
                'transaction_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['transaction_type']]);
    });
});
