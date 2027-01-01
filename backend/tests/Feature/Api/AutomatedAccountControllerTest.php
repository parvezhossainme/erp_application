<?php

use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Sale;
use App\Models\User;
use App\Services\AutomatedAccountService;
use App\Services\LedgerPostingService;
use Database\Seeders\ChartOfAccountSeeder;

beforeEach(function () {
    $this->seed(ChartOfAccountSeeder::class);
});

/**
 * @param  array<string, int>  $overrides
 * @return array{accounts: array<string, int>}
 */
function automatedAccountsPayload(array $overrides = []): array
{
    $service = app(AutomatedAccountService::class);
    $accounts = [];

    foreach (AutomatedAccountService::DEFINITIONS as $key => $definition) {
        $accounts[$key] = $service->accountId($key);
    }

    return ['accounts' => array_merge($accounts, $overrides)];
}

describe('automated accounts', function () {
    it('lists all automated accounts with the seeded defaults', function () {
        $this->getJson('/api/automated-accounts')->assertStatus(401);

        $response = $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/automated-accounts')
            ->assertOk()
            ->assertJsonCount(count(AutomatedAccountService::DEFINITIONS), 'data');

        $rows = collect($response->json('data'))->keyBy('key');

        expect($rows['petty_cash']['account_number'])->toBe('1110')
            ->and($rows['petty_cash']['account_name'])->toBe('Petty Cash')
            ->and($rows['petty_cash']['account_type'])->toBe('Asset')
            ->and($rows['accounts_payable']['account_number'])->toBe('2110')
            ->and($rows['sales_revenue']['account_type'])->toBe('Revenue');
    });

    it('updates the mapping and requires the ledger update permission', function () {
        $revenue = ChartOfAccount::factory()->revenue()->create(['account_number' => '4199', 'name' => 'Other Sales']);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['sales_revenue' => $revenue->id]))
            ->assertForbidden();

        $this->actingAs(adminUser(), 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['sales_revenue' => $revenue->id]))
            ->assertOk()
            ->assertJsonPath('data.7.key', 'sales_revenue')
            ->assertJsonPath('data.7.account_id', $revenue->id);

        $this->assertDatabaseHas('chart_of_accounts', ['id' => $revenue->id, 'automated_key' => 'sales_revenue']);
        $this->assertDatabaseHas('chart_of_accounts', ['account_number' => '4110', 'automated_key' => null]);
        expect(app(LedgerPostingService::class)->automatedAccountId(AutomatedAccountService::SALES_REVENUE))
            ->toBe($revenue->id);
    });

    it('rejects wrong types, groups, inactive, closed, pending, duplicate and unknown choices', function () {
        $actor = adminUser();

        $wrongType = ChartOfAccount::factory()->asset()->create();
        $this->actingAs($actor, 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['sales_revenue' => $wrongType->id]))
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['accounts.sales_revenue']]);

        $group = ChartOfAccount::factory()->asset()->group()->create();
        $this->actingAs($actor, 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['accounts_receivable' => $group->id]))
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['accounts.accounts_receivable']]);

        $inactive = ChartOfAccount::factory()->asset()->inactive()->create();
        $this->actingAs($actor, 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['petty_cash' => $inactive->id]))
            ->assertStatus(422);

        $closed = ChartOfAccount::factory()->asset()->closed()->create();
        $this->actingAs($actor, 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['employee_advances' => $closed->id]))
            ->assertStatus(422);

        $pending = ChartOfAccount::factory()->asset()->pending()->create();
        $this->actingAs($actor, 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['inventory' => $pending->id]))
            ->assertStatus(422);

        $leaf = ChartOfAccount::factory()->asset()->create();
        $this->actingAs($actor, 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload([
                'petty_cash' => $leaf->id,
                'accounts_receivable' => $leaf->id,
            ]))
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['accounts']]);

        $this->actingAs($actor, 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['unknown_key' => $leaf->id]))
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['accounts']]);
    });

    it('moves the automated key to the first child and keeps it on the first child for later children', function () {
        $actor = adminUser();
        $pettyCash = ChartOfAccount::where('account_number', '1110')->firstOrFail();
        $employee = Employee::factory()->create();
        $bank = ChartOfAccount::where('account_number', '1130')->firstOrFail();

        $first = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Petty Cash Box 1',
                'parent_id' => $pettyCash->id,
                'is_transaction' => true,
                'opening_balance' => 0,
            ])
            ->assertCreated()
            ->json('data.id');

        expect($pettyCash->fresh()->is_transaction)->toBeFalse()
            ->and($pettyCash->fresh()->automated_key)->toBeNull()
            ->and(ChartOfAccount::find($first)->automated_key)->toBe('petty_cash')
            ->and(ChartOfAccount::find($first)->isApproved())->toBeTrue()
            ->and(app(AutomatedAccountService::class)->accountId(AutomatedAccountService::PETTY_CASH))->toBe($first);

        // The child inherits the automated key and is approved automatically,
        // so money can be withdrawn into it without a manual approval step.
        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/accounting/cash-withdraws', [
                'credit_account_id' => $bank->id,
                'debit_account_id' => $first,
                'withdraw_by_emp_id' => $employee->id,
                'withdraw_date' => today()->toDateString(),
                'amount' => 500,
            ])
            ->assertCreated();

        $second = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Petty Cash Box 2',
                'parent_id' => $pettyCash->id,
                'is_transaction' => true,
                'opening_balance' => 0,
            ])
            ->assertCreated()
            ->json('data.id');
        approvePending(ChartOfAccount::class);

        expect(ChartOfAccount::find($first)->automated_key)->toBe('petty_cash')
            ->and(ChartOfAccount::find($second)->automated_key)->toBeNull();

        $this->actingAs($actor, 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['petty_cash' => $second]))
            ->assertOk()
            ->assertJsonPath('data.0.account_id', $second);

        expect(ChartOfAccount::find($first)->automated_key)->toBeNull()
            ->and(ChartOfAccount::find($second)->automated_key)->toBe('petty_cash');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/accounting/cash-withdraws', [
                'credit_account_id' => $bank->id,
                'debit_account_id' => $first,
                'withdraw_by_emp_id' => $employee->id,
                'withdraw_date' => today()->toDateString(),
                'amount' => 500,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['debit_account_id']]);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/accounting/cash-withdraws', [
                'credit_account_id' => $bank->id,
                'debit_account_id' => $second,
                'withdraw_by_emp_id' => $employee->id,
                'withdraw_date' => today()->toDateString(),
                'amount' => 500,
            ])
            ->assertCreated();
    });

    it('rejects a non-transaction child under an automated account', function () {
        $payable = ChartOfAccount::where('account_number', '2110')->firstOrFail();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Payable Group',
                'parent_id' => $payable->id,
                'is_transaction' => false,
                'opening_balance' => 0,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['is_transaction']]);
    });

    it('rejects deleting or disabling a mapped automated account', function () {
        $actor = adminUser();
        $custom = ChartOfAccount::factory()->asset()->create(['account_number' => '1999', 'name' => 'Custom Petty Cash']);

        $this->actingAs($actor, 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['petty_cash' => $custom->id]))
            ->assertOk();

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/ledger-accounts/{$custom->id}")
            ->assertStatus(422);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$custom->id}", ['active_status' => false])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['active_status']]);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$custom->id}", ['is_closed' => true])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['is_closed']]);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$custom->id}", ['is_transaction' => false])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['is_transaction']]);
    });

    it('uses the updated mapping as the default for new sales', function () {
        $actor = adminUser();
        $revenue = ChartOfAccount::factory()->revenue()->create(['account_number' => '4199', 'name' => 'Other Sales']);

        $this->actingAs($actor, 'sanctum')
            ->putJson('/api/automated-accounts', automatedAccountsPayload(['sales_revenue' => $revenue->id]))
            ->assertOk();

        $customer = Customer::factory()->create();

        $saleId = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/sales', [
                'customer_id' => $customer->id,
                'invoice_number' => 'SINV-AUTO-001',
                'issue_date' => today()->toDateString(),
                'items' => [
                    ['item_name' => 'Consulting', 'qty' => 1, 'unit_price' => 100],
                ],
            ])
            ->assertCreated()
            ->json('data.id');

        expect(Sale::find($saleId)->credit_account_id)->toBe($revenue->id);
    });
});
