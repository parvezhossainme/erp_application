<?php

use App\Models\AccountType;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Supplier;
use Database\Seeders\ChartOfAccountSeeder;

beforeEach(function () {
    $this->seed(ChartOfAccountSeeder::class);
    $this->actor = adminUser();
    $this->cash = ChartOfAccount::query()->where('account_number', '1110')->firstOrFail();
});

function monetarySalePayload(int $customerId, array $items = [], array $overrides = []): array
{
    return [
        'customer_id' => $customerId,
        'invoice_number' => 'MON-SALE-'.fake()->unique()->numerify('####'),
        'issue_date' => today()->toDateString(),
        'items' => $items ?: [['item_name' => 'Item', 'qty' => 1, 'unit_price' => 10, 'discount' => 0, 'vat' => 0]],
        ...$overrides,
    ];
}

function monetaryPurchasePayload(int $supplierId, array $items = [], array $overrides = []): array
{
    return [
        'supplier_id' => $supplierId,
        'purchase_type' => 'asset_item',
        'invoice_number' => 'MON-PUR-'.fake()->unique()->numerify('####'),
        'issue_date' => today()->toDateString(),
        'purchase_date' => today()->toDateString(),
        'items' => $items ?: [['item_name' => 'Item', 'qty' => 1, 'unit_price' => 10, 'discount' => 0, 'vat' => 0]],
        ...$overrides,
    ];
}

it('rejects oversized and sub-paisa opening balances', function () {
    $actor = $this->actor;

    foreach ([10000000000000, 10.005] as $amount) {
        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/customers', ['name' => 'Bad Balance', 'opening_balance' => $amount])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['opening_balance']]);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/suppliers', ['name' => 'Bad Supplier', 'supplier_type' => 'goods', 'opening_balance' => $amount])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['opening_balance']]);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Bad Account',
                'account_type_id' => AccountType::ASSET,
                'is_transaction' => true,
                'opening_balance' => $amount,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['opening_balance']]);
    }
});

it('rejects oversized and sub-paisa sale and purchase line values', function () {
    $customer = Customer::factory()->create();
    $supplier = Supplier::factory()->create();

    foreach (['unit_price' => 10000000000000, 'discount' => 10.005, 'vat' => 10.005] as $field => $value) {
        $item = ['item_name' => 'Item', 'qty' => 1, 'unit_price' => 10, 'discount' => 0, 'vat' => 0, $field => $value];

        $this->actingAs($this->actor, 'sanctum')
            ->postJson('/api/sales', monetarySalePayload($customer->id, [$item]))
            ->assertStatus(422);

        $this->actingAs($this->actor, 'sanctum')
            ->postJson('/api/purchases', monetaryPurchasePayload($supplier->id, [$item]))
            ->assertStatus(422);
    }

    $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/sales', monetarySalePayload($customer->id, [], ['overall_vat' => 10000000000000]))
        ->assertStatus(422);

    $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/purchases', monetaryPurchasePayload($supplier->id, [], ['overall_discount' => 10.005]))
        ->assertStatus(422);
});

it('rejects oversized and sub-paisa payment, transfer, withdrawal and expense amounts', function () {
    $actor = $this->actor;
    $supplier = Supplier::factory()->create(['opening_balance' => 0]);

    $saleId = $this->actingAs($actor, 'sanctum')
        ->postJson('/api/sales', monetarySalePayload(Customer::factory()->create()->id))
        ->assertCreated()
        ->json('data.id');
    $this->actingAs($actor, 'sanctum')->postJson("/api/sales/{$saleId}/approve")->assertOk();

    foreach ([10000000000000, 10.005] as $amount) {
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/sales/{$saleId}/payments", [
                'payment_account_id' => $this->cash->id,
                'amount' => $amount,
                'payment_date' => today()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['amount']]);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/accounting/purchase/payment/store', [
                'supplier_id' => $supplier->id,
                'payment_account_id' => $this->cash->id,
                'payment_date' => today()->toDateString(),
                'bill_amount' => $amount,
            ])
            ->assertStatus(422);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/accounting/internal-fund-transfer-store', [
                'credit_account_id' => $this->cash->id,
                'debit_account_id' => ChartOfAccount::query()->where('account_number', '1130')->value('id'),
                'receipt_no' => 'MON-FT-'.fake()->unique()->numerify('####'),
                'transfer_date' => today()->toDateString(),
                'amount' => $amount,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['amount']]);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/accounting/cash-withdraws', [
                'credit_account_id' => $this->cash->id,
                'debit_account_id' => ChartOfAccount::query()->where('account_number', '1120')->value('id'),
                'withdraw_by_emp_id' => Employee::factory()->create()->id,
                'withdraw_date' => today()->toDateString(),
                'amount' => $amount,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['amount']]);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/income-expenses', [
                'type' => 'expense',
                'income_expense_account_id' => ChartOfAccount::query()->where('account_number', '5220')->value('id'),
                'payment_account_id' => $this->cash->id,
                'amount' => $amount,
                'transaction_date' => today()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['amount']]);
    }
});
