<?php

use App\Models\AccountTransaction;
use App\Models\AccountType;
use App\Models\ChartOfAccount;
use App\Models\IncomeExpenseTransaction;
use App\Models\Sale;
use App\Models\SupplierTransaction;
use App\Models\User;
use App\Rules\PostableAccount;
use App\Services\AccountReportService;
use App\Services\LedgerPostingService;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Support\Facades\Validator;

describe('index', function () {
    it('returns 401 when no token is provided', function () {
        $this->getJson('/api/ledger-accounts')->assertStatus(401);
    });

    it('returns a paginated list of accounts', function () {
        $actor = adminUser();
        ChartOfAccount::factory()->count(3)->create();

        $response = $this->actingAs($actor, 'sanctum')->getJson('/api/ledger-accounts');

        $response->assertOk()->assertJsonCount(3, 'data.accounts');
    });

    it('filters accounts by account type', function () {
        $actor = adminUser();
        ChartOfAccount::factory()->asset()->create();
        ChartOfAccount::factory()->expense()->create();

        $response = $this->actingAs($actor, 'sanctum')->getJson('/api/ledger-accounts?account_type_id='.AccountType::ASSET);

        $response->assertOk()->assertJsonCount(1, 'data.accounts');
    });

    it('filters accounts by parent and transaction flag', function () {
        $actor = adminUser();
        $group = ChartOfAccount::factory()->asset()->group()->create();
        ChartOfAccount::factory()->asset()->create(['parent_id' => $group->id]);
        ChartOfAccount::factory()->asset()->create();

        $this->actingAs($actor, 'sanctum')->getJson("/api/ledger-accounts?parent_id={$group->id}")
            ->assertOk()->assertJsonCount(1, 'data.accounts');

        $this->actingAs($actor, 'sanctum')->getJson('/api/ledger-accounts?is_transaction=0')
            ->assertOk()->assertJsonCount(1, 'data.accounts');
    });

    it('filters accounts by closed flag', function () {
        $actor = adminUser();
        ChartOfAccount::factory()->create(['is_closed' => true]);
        ChartOfAccount::factory()->count(2)->create(['is_closed' => false]);

        $this->actingAs($actor, 'sanctum')->getJson('/api/ledger-accounts?is_closed=0')
            ->assertOk()->assertJsonCount(2, 'data.accounts');
    });

    it('searches accounts by account type name', function () {
        $actor = adminUser();
        ChartOfAccount::factory()->asset()->create();
        ChartOfAccount::factory()->expense()->create();

        $this->actingAs($actor, 'sanctum')->getJson('/api/ledger-accounts?search=Expense')
            ->assertOk()
            ->assertJsonCount(1, 'data.accounts')
            ->assertJsonPath('data.accounts.0.account_type', 'Expense');
    });

    it('includes the creator name', function () {
        $actor = adminUser();
        ChartOfAccount::factory()->create(['created_by' => $actor->id]);

        $this->actingAs($actor, 'sanctum')->getJson('/api/ledger-accounts')
            ->assertOk()
            ->assertJsonPath('data.accounts.0.created_by_name', $actor->name);
    });
});

describe('options', function () {
    it('returns 401 when no token is provided', function () {
        $this->getJson('/api/ledger-accounts/options')->assertStatus(401);
    });

    it('returns 403 without the ledger-accounts.view permission', function () {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/ledger-accounts/options')
            ->assertForbidden();
    });

    it('returns every account with only the dropdown fields', function () {
        $actor = adminUser();
        ChartOfAccount::factory()->count(20)->expense()->create();
        $account = ChartOfAccount::factory()->asset()->closed()->create(['account_number' => '1-001', 'name' => 'Petty Cash']);

        $response = $this->actingAs($actor, 'sanctum')->getJson('/api/ledger-accounts/options');

        $response->assertOk()
            ->assertJsonCount(21, 'data')
            ->assertExactJsonStructure(['success', 'message', 'code', 'data' => ['*' => [
                'id', 'account_number', 'name', 'account_type_id', 'account_type', 'parent_id',
                'sibling_level', 'is_transaction', 'is_closed', 'has_children', 'is_selectable',
            ]]])
            ->assertJsonPath('data.0', [
                'id' => $account->id,
                'account_number' => '1-001',
                'name' => 'Petty Cash',
                'account_type_id' => AccountType::ASSET,
                'account_type' => 'Asset',
                'parent_id' => null,
                'sibling_level' => 0,
                'is_transaction' => true,
                'is_closed' => true,
                'has_children' => false,
                'is_selectable' => false,
            ]);
    });

    it('applies the same filters as the index', function () {
        $actor = adminUser();
        $wanted = ChartOfAccount::factory()->asset()->create();
        ChartOfAccount::factory()->expense()->create();
        ChartOfAccount::factory()->asset()->group()->create();
        ChartOfAccount::factory()->asset()->closed()->create();
        ChartOfAccount::factory()->asset()->inactive()->create();
        ChartOfAccount::factory()->asset()->pending()->create();

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/ledger-accounts/options?'.http_build_query([
                'account_type_id' => AccountType::ASSET,
                'is_transaction' => 1,
                'is_closed' => 0,
                'active_status' => 1,
                'approved' => 1,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $wanted->id);
    });

    it('filters by parent and search text', function () {
        $actor = adminUser();
        $group = ChartOfAccount::factory()->asset()->group()->create();
        $child = ChartOfAccount::factory()->asset()->create(['parent_id' => $group->id, 'name' => 'Bank Alpha']);
        ChartOfAccount::factory()->asset()->create(['parent_id' => $group->id, 'name' => 'Vault']);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/ledger-accounts/options?parent_id={$group->id}&search=Alpha")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $child->id);
    });

    it('includes ancestor groups as non-selectable rows when include_groups is requested', function () {
        $actor = adminUser();
        $root = ChartOfAccount::factory()->asset()->group()->create(['account_number' => '1000', 'name' => 'Assets']);
        $group = ChartOfAccount::factory()->asset()->group()->create([
            'parent_id' => $root->id,
            'account_number' => '1100',
            'name' => 'Current Assets',
        ]);
        $leaf = ChartOfAccount::factory()->asset()->create([
            'parent_id' => $group->id,
            'account_number' => '1110',
            'name' => 'Petty Cash',
        ]);
        ChartOfAccount::factory()->expense()->create();

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson('/api/ledger-accounts/options?account_type_id='.AccountType::ASSET.'&is_transaction=1&include_groups=1')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $rows = collect($response->json('data'))->keyBy('id');

        expect($rows[$root->id]['is_selectable'])->toBeFalse()
            ->and($rows[$root->id]['has_children'])->toBeTrue()
            ->and($rows[$root->id]['sibling_level'])->toBe(0)
            ->and($rows[$group->id]['is_selectable'])->toBeFalse()
            ->and($rows[$group->id]['parent_id'])->toBe($root->id)
            ->and($rows[$group->id]['sibling_level'])->toBe(1)
            ->and($rows[$leaf->id]['is_selectable'])->toBeTrue()
            ->and($rows[$leaf->id]['parent_id'])->toBe($group->id)
            ->and($rows[$leaf->id]['sibling_level'])->toBe(2);
    });

    it('returns bank payment accounts with their group ancestors', function () {
        $actor = adminUser();
        $root = ChartOfAccount::factory()->asset()->group()->create(['account_number' => '1000', 'name' => 'Assets']);
        $group = ChartOfAccount::factory()->asset()->group()->create([
            'parent_id' => $root->id,
            'account_number' => '1100',
            'name' => 'Current Assets',
        ]);
        $bank = ChartOfAccount::factory()->asset()->create([
            'parent_id' => $group->id,
            'account_number' => '1130',
            'name' => 'Bank Accounts',
        ]);
        $advance = ChartOfAccount::factory()->asset()->create([
            'parent_id' => $group->id,
            'account_number' => '1191',
            'name' => 'Employee Advances',
        ]);
        ChartOfAccount::factory()->expense()->create();

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson('/api/hr/payment-accounts')
            ->assertOk();

        $rows = collect($response->json('data'))->keyBy('id');

        expect($rows->keys()->all())->toContain($root->id, $group->id, $bank->id)
            ->and($rows->keys()->all())->not->toContain($advance->id)
            ->and($rows[$bank->id]['is_selectable'])->toBeTrue()
            ->and($rows[$group->id]['is_selectable'])->toBeFalse();
    });
});

describe('postable account rule', function () {
    it('rejects group and inactive accounts and accepts an open leaf transaction account', function () {
        $parent = ChartOfAccount::factory()->asset()->create(['is_transaction' => true]);
        ChartOfAccount::factory()->asset()->create(['parent_id' => $parent->id]);
        $inactive = ChartOfAccount::factory()->asset()->inactive()->create();
        $leaf = ChartOfAccount::factory()->asset()->create();

        $rules = ['account_id' => [new PostableAccount]];

        expect(Validator::make(['account_id' => $parent->id], $rules)->fails())->toBeTrue()
            ->and(Validator::make(['account_id' => $inactive->id], $rules)->fails())->toBeTrue()
            ->and(Validator::make(['account_id' => $leaf->id], $rules)->passes())->toBeTrue();
    });
});

describe('children', function () {
    it('returns hierarchy options with balance and child metadata', function () {
        $actor = adminUser();
        $root = ChartOfAccount::factory()->asset()->group()->create(['account_number' => '1000', 'name' => 'Assets']);
        $child = ChartOfAccount::factory()->asset()->create([
            'parent_id' => $root->id,
            'account_number' => '1100',
            'name' => 'Cash',
            'opening_balance' => 25,
        ]);
        $expense = ChartOfAccount::factory()->expense()->create();

        app(LedgerPostingService::class)->post(null, ['date' => today()->toDateString()], [
            ['account_id' => $child->id, 'debit' => 100],
            ['account_id' => $expense->id, 'credit' => 100],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/ledger-accounts/children?parent_id={$root->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $child->id)
            ->assertJsonPath('data.0.balance', 100)
            ->assertJsonPath('data.0.opening_balance', 25)
            ->assertJsonPath('data.0.has_children', false)
            ->assertJsonPath('data.0.is_transaction', true);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/ledger-accounts/children?account_type_id='.AccountType::ASSET)
            ->assertOk()
            ->assertJsonPath('data.0.id', $root->id)
            ->assertJsonPath('data.0.has_children', true);
    });
});

describe('account types', function () {
    it('lists the five account types', function () {
        $actor = adminUser();

        $this->actingAs($actor, 'sanctum')->getJson('/api/account-types')
            ->assertOk()
            ->assertJsonCount(5, 'data.account_types')
            ->assertJsonPath('data.account_types.0.name', 'Asset');
    });
});

describe('store', function () {
    it('requires a name and an account type or parent', function () {
        $actor = adminUser();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['name', 'account_type_id']]);
    });

    it('rejects an unknown account type', function () {
        $actor = adminUser();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Cash', 'account_type_id' => 99])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['account_type_id']]);
    });

    it('creates a top-level account at level zero', function () {
        $actor = adminUser();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Assets', 'account_number' => '1000', 'account_type_id' => AccountType::ASSET]);
        approvePending();

        $response->assertStatus(201)
            ->assertJsonPath('data.account_type', 'Asset')
            ->assertJsonPath('data.sibling_level', 0)
            ->assertJsonPath('data.is_transaction', false);
        $this->assertDatabaseHas('chart_of_accounts', ['name' => 'Assets', 'created_by' => $actor->id]);
    });

    it('creates a child account that inherits its parent type and level', function () {
        $actor = adminUser();
        $group = ChartOfAccount::factory()->expense()->group()->create();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Rent', 'parent_id' => $group->id, 'is_transaction' => true]);
        approvePending();

        $response->assertStatus(201)
            ->assertJsonPath('data.account_type_id', AccountType::EXPENSE)
            ->assertJsonPath('data.sibling_level', 1)
            ->assertJsonPath('data.parent_name', $group->name);
    });

    it('allows a child under a transaction account and turns the parent into a group', function () {
        $actor = adminUser();
        $leaf = ChartOfAccount::factory()->asset()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Sub', 'parent_id' => $leaf->id, 'is_transaction' => true])
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $leaf->id);

        expect($leaf->fresh()->is_transaction)->toBeFalse();
        approvePending();
    });

    it('rejects a child whose type differs from its parent', function () {
        $actor = adminUser();
        $group = ChartOfAccount::factory()->asset()->group()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Sub', 'parent_id' => $group->id, 'account_type_id' => AccountType::EXPENSE])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['account_type_id']]);
    });

    it('rejects a duplicate account number', function () {
        $actor = adminUser();
        ChartOfAccount::factory()->create(['account_number' => '1110']);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Dup', 'account_number' => '1110', 'account_type_id' => AccountType::ASSET])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['account_number']]);
    });
});

describe('store opening balance', function () {
    it('posts an asset opening balance as a journal entry against Capital', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Petty Cash', 'account_type_id' => AccountType::ASSET, 'is_transaction' => true, 'opening_balance' => 500])
            ->assertStatus(201)
            ->assertJsonPath('data.opening_balance', 500)
            ->assertJsonPath('data.approved_at', null);
        approvePending();

        $account = ChartOfAccount::find($response->json('data.id'));
        $entry = AccountTransaction::query()->whereMorphedTo('source', $account)->sole();
        $capital = ChartOfAccount::where('account_number', '3110')->first();

        expect($entry->general_particular)->toBe('Initial Ledger account setup')
            ->and((float) $entry->total_amount)->toBe(500.0)
            ->and($capital->balance)->toBe(500.0);
    });

    it('posts a liability opening balance as a credit to the account and a debit to Capital', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Advance Received from Customer', 'account_type_id' => AccountType::LIABILITY, 'is_transaction' => true, 'opening_balance' => 20000])
            ->assertStatus(201)
            ->assertJsonPath('data.opening_balance', 20000)
            ->assertJsonPath('data.approved_at', null);
        approvePending();

        $account = ChartOfAccount::find($response->json('data.id'));
        $capital = ChartOfAccount::where('account_number', '3110')->first();
        $entry = AccountTransaction::query()->whereMorphedTo('source', $account)->with('details')->sole();

        expect($entry->details)->toHaveCount(2)
            ->and((float) $entry->details->firstWhere('chart_of_account_id', $capital->id)->debit)->toBe(20000.0)
            ->and((float) $entry->details->firstWhere('chart_of_account_id', $account->id)->credit)->toBe(20000.0)
            ->and($capital->balance)->toBe(-20000.0);

        $reports = app(AccountReportService::class);
        $trialBalance = $reports->trialBalance(today()->toDateString(), today()->toDateString(), 'as_of_date');
        $balanceSheet = $reports->balanceSheet();

        expect($trialBalance['total_debit'])->toBe($trialBalance['total_credit'])
            ->and($balanceSheet['total_liabilities'])->toBe(20000.0)
            ->and($balanceSheet['total_equity'])->toBe(-20000.0)
            ->and($balanceSheet['is_balanced'])->toBeTrue();
    });

    it('posts each account type opening balance on its normal side', function (int $accountTypeId, float $expectedCapitalBalance) {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Opening Test', 'account_type_id' => $accountTypeId, 'is_transaction' => true, 'opening_balance' => 750])
            ->assertStatus(201)
            ->assertJsonPath('data.approved_at', null);
        approvePending();

        $entry = AccountTransaction::query()->whereMorphedTo('source', ChartOfAccount::find($response->json('data.id')))->with('details')->sole();

        expect((float) $entry->details->sum('debit'))->toBe((float) $entry->details->sum('credit'))
            ->and(ChartOfAccount::where('account_number', '3110')->first()->balance)->toBe($expectedCapitalBalance);
    })->with([
        'asset' => [AccountType::ASSET, 750.0],
        'expense' => [AccountType::EXPENSE, 750.0],
        'liability' => [AccountType::LIABILITY, -750.0],
        'equity' => [AccountType::OWNER_EQUITY, -750.0],
        'revenue' => [AccountType::REVENUE, -750.0],
    ]);

    it('skips the opening entry when Capital has not been seeded', function () {
        $actor = adminUser();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Bank Loan', 'account_type_id' => AccountType::LIABILITY, 'is_transaction' => true, 'opening_balance' => 500])
            ->assertStatus(201)
            ->assertJsonPath('data.balance', 0);
        approvePending();

        expect(AccountTransaction::query()->whereMorphedTo('source', ChartOfAccount::find($response->json('data.id')))->exists())->toBeFalse();
    });

    it('rejects a negative opening balance', function () {
        $actor = adminUser();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Cash', 'account_type_id' => AccountType::ASSET, 'opening_balance' => -1])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['opening_balance']]);
    });

    it('rejects an opening balance on a non-transaction account', function () {
        $actor = adminUser();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Group With Balance',
                'account_type_id' => AccountType::ASSET,
                'is_transaction' => false,
                'opening_balance' => 100,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['opening_balance']]);
    });

    it('rejects an opening balance with fractions smaller than one paisa', function () {
        $actor = adminUser();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Sub-cent Balance',
                'account_type_id' => AccountType::ASSET,
                'is_transaction' => true,
                'opening_balance' => 100.005,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['opening_balance']]);
    });

    it('rejects an opening balance above the ledger decimal limit', function () {
        $actor = adminUser();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Overflow Balance',
                'account_type_id' => AccountType::ASSET,
                'is_transaction' => true,
                'opening_balance' => 10000000000000,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['opening_balance']]);
    });
});

describe('approval lifecycle', function () {
    it('approves a zero-balance account without posting a journal entry', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Zero Balance Account',
                'account_number' => '9930',
                'account_type_id' => AccountType::ASSET,
                'is_transaction' => true,
                'opening_balance' => 0,
            ])
            ->assertCreated()
            ->assertJsonPath('data.approved_at', null)
            ->assertJsonPath('data.balance', 0);

        $account = ChartOfAccount::find($response->json('data.id'));
        expect($account->isApproved())->toBeFalse()
            ->and(AccountTransaction::query()->whereMorphedTo('source', $account)->exists())->toBeFalse();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/ledger-accounts/{$account->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.approved_by', $actor->id)
            ->assertJsonPath('data.balance', 0);

        $account->refresh();
        expect($account->isApproved())->toBeTrue()
            ->and((float) $account->balance)->toBe(0.0)
            ->and(AccountTransaction::query()->whereMorphedTo('source', $account)->exists())->toBeFalse();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/ledger-accounts/{$account->id}/approve")
            ->assertStatus(422);

        assertTrialBalanceBalanced();
        assertLedgerAuditClean();
    });

    it('posts the opening balance on approval and shows it in the account list', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Approved Opening Account',
                'account_number' => '9931',
                'account_type_id' => AccountType::ASSET,
                'is_transaction' => true,
                'opening_balance' => 1250.50,
                'opening_date' => '2026-01-15',
            ])
            ->assertCreated()
            ->assertJsonPath('data.approved_at', null)
            ->assertJsonPath('data.balance', 0);

        $account = ChartOfAccount::find($response->json('data.id'));
        expect(AccountTransaction::query()->whereMorphedTo('source', $account)->exists())->toBeFalse();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/ledger-accounts/{$account->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.approved_by', $actor->id);

        $account->refresh();
        assertActiveEntryLines($account, ['9931' => [1250.5, 0], '3110' => [0, 1250.5]]);
        expect((float) $account->balance)->toBe(1250.5);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/ledger-accounts?search=Approved%20Opening%20Account')
            ->assertOk()
            ->assertJsonPath('data.accounts.0.account_number', '9931')
            ->assertJsonPath('data.accounts.0.approved_by', $actor->id)
            ->assertJsonPath('data.accounts.0.balance', 1250.5);

        assertTrialBalanceBalanced();
        assertLedgerAuditClean();
    });

    it('posts the maximum allowed opening balance as a balanced entry', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();

        $id = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Maximum Opening Account',
                'account_number' => '9932',
                'account_type_id' => AccountType::ASSET,
                'is_transaction' => true,
                'opening_balance' => 9999999999999.99,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/ledger-accounts/{$id}/approve")
            ->assertOk();

        $account = ChartOfAccount::find($id);
        $entry = activeLedgerEntry($account);

        expect($entry)->not->toBeNull()
            ->and(round((float) $entry->details->sum('debit'), 2))->toBe(round((float) $entry->details->sum('credit'), 2))
            ->and($entry->details)->toHaveCount(2);

        assertLedgerAuditClean();
    });

    it('does not post an opening balance for a group account', function () {
        $group = ChartOfAccount::factory()->asset()->group()->pending()->create(['opening_balance' => 500]);
        $actor = adminUser();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/ledger-accounts/{$group->id}/approve")
            ->assertOk();

        expect(AccountTransaction::query()->whereMorphedTo('source', $group->fresh())->exists())->toBeFalse();
    });

    it('requires the approve permission to approve an account', function () {
        $account = ChartOfAccount::factory()->pending()->create();
        $actor = User::factory()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/ledger-accounts/{$account->id}/approve")
            ->assertForbidden();

        expect($account->fresh()->isApproved())->toBeFalse();
    });
});

describe('next account number', function () {
    it('suggests the next child number under the parent number', function () {
        $actor = adminUser();
        $group = ChartOfAccount::factory()->asset()->group()->create(['account_number' => '1000']);
        ChartOfAccount::factory()->asset()->create(['parent_id' => $group->id, 'account_number' => '1000.1']);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/ledger-accounts/{$group->id}/next-account-number")
            ->assertOk()
            ->assertJsonPath('data.account_number', '1000.2');
    });

    it('skips a number that is already taken', function () {
        $actor = adminUser();
        $group = ChartOfAccount::factory()->asset()->group()->create(['account_number' => '2000']);
        ChartOfAccount::factory()->asset()->create(['account_number' => '2000.1']);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/ledger-accounts/{$group->id}/next-account-number")
            ->assertOk()
            ->assertJsonPath('data.account_number', '2000.2');
    });
});

describe('update', function () {
    it('does not allow changing the account type', function () {
        $actor = adminUser();
        $account = ChartOfAccount::factory()->asset()->create();

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$account->id}", ['account_type_id' => AccountType::EXPENSE])
            ->assertOk();
        approvePending();

        $this->assertDatabaseHas('chart_of_accounts', ['id' => $account->id, 'account_type_id' => AccountType::ASSET]);
    });

    it('reposts its opening entry at the new date when the account is edited', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();

        $id = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Advance Received from Customer', 'account_type_id' => AccountType::LIABILITY, 'is_transaction' => true, 'opening_balance' => 20000, 'opening_date' => '2026-01-01'])
            ->json('data.id');
        approvePending();

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$id}", ['name' => 'Customer Advances', 'opening_date' => '2026-02-01', 'opening_balance' => 99999])
            ->assertOk()
            ->assertJsonPath('data.opening_balance', 20000)
            ->assertJsonPath('data.approved_at', null);
        approvePending();

        $account = ChartOfAccount::find($id);
        $entry = activeLedgerEntry($account);

        expect($entry->date->toDateString())->toBe('2026-02-01')
            ->and((float) $account->balance)->toBe(20000.0);
    });

    it('moves an account and re-levels its subtree', function () {
        $actor = adminUser();
        $root = ChartOfAccount::factory()->asset()->group()->create();
        $other = ChartOfAccount::factory()->asset()->group()->create(['parent_id' => $root->id]);
        $moving = ChartOfAccount::factory()->asset()->group()->create();
        $child = ChartOfAccount::factory()->asset()->create(['parent_id' => $moving->id]);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$moving->id}", ['parent_id' => $other->id])
            ->assertOk()
            ->assertJsonPath('data.sibling_level', 2);
        approvePending();

        expect($child->fresh()->sibling_level)->toBe(3);
    });

    it('rejects moving an account beneath its own child', function () {
        $actor = adminUser();
        $parent = ChartOfAccount::factory()->asset()->group()->create();
        $child = ChartOfAccount::factory()->asset()->group()->create(['parent_id' => $parent->id]);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$parent->id}", ['parent_id' => $child->id])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['parent_id']]);
    });

    it('rejects turning an account with children into a transaction account', function () {
        $actor = adminUser();
        $parent = ChartOfAccount::factory()->asset()->group()->create();
        ChartOfAccount::factory()->asset()->create(['parent_id' => $parent->id]);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$parent->id}", ['is_transaction' => true])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['is_transaction']]);
    });

    it('rejects turning a transaction account with a balance into a group account', function () {
        $actor = adminUser();
        $account = ChartOfAccount::factory()->asset()->create();
        $expense = ChartOfAccount::factory()->expense()->create();

        app(LedgerPostingService::class)->post(null, ['date' => today()->toDateString()], [
            ['account_id' => $account->id, 'debit' => 250],
            ['account_id' => $expense->id, 'credit' => 250],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$account->id}", ['is_transaction' => false])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['is_transaction']]);
    });

    it('moves an account under a balance-holding parent and transfers the parent activity to it', function () {
        $actor = adminUser();
        $parent = ChartOfAccount::factory()->asset()->create();
        $expense = ChartOfAccount::factory()->expense()->create();
        $moving = ChartOfAccount::factory()->asset()->create();

        app(LedgerPostingService::class)->post(null, ['date' => today()->toDateString()], [
            ['account_id' => $parent->id, 'debit' => 300],
            ['account_id' => $expense->id, 'credit' => 300],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$moving->id}", ['parent_id' => $parent->id])
            ->assertOk();

        $parent->refresh();
        $moving->refresh();

        expect($parent->is_transaction)->toBeFalse()
            ->and((float) $parent->balance)->toBe(0.0)
            ->and($parent->journalLines()->count())->toBe(0)
            ->and((float) $moving->balance)->toBe(300.0);
    });

    it('rejects moving a group account under a balance-holding parent', function () {
        $actor = adminUser();
        $parent = ChartOfAccount::factory()->asset()->create();
        $expense = ChartOfAccount::factory()->expense()->create();
        $group = ChartOfAccount::factory()->asset()->group()->create();

        app(LedgerPostingService::class)->post(null, ['date' => today()->toDateString()], [
            ['account_id' => $parent->id, 'debit' => 300],
            ['account_id' => $expense->id, 'credit' => 300],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$group->id}", ['parent_id' => $parent->id])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['parent_id']]);
    });

    it('only lets a predefined account be renamed or deactivated', function () {
        $actor = adminUser();
        $account = ChartOfAccount::factory()->asset()->predefined()->create();

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$account->id}", ['is_closed' => true])
            ->assertStatus(422);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$account->id}", ['name' => 'Renamed'])
            ->assertOk();
        approvePending();
    });
});

describe('parent account balance rule', function () {
    it('moves a transaction parent balance and document references to its first child', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();
        $parent = ChartOfAccount::where('account_number', '1130')->firstOrFail();
        $expense = ChartOfAccount::where('account_number', '5210')->firstOrFail();

        app(LedgerPostingService::class)->post(null, ['date' => today()->toDateString()], [
            ['account_id' => $parent->id, 'debit' => 1000],
            ['account_id' => $expense->id, 'credit' => 1000],
        ]);
        $transaction = IncomeExpenseTransaction::factory()->create([
            'type' => 'expense',
            'income_expense_account_id' => $expense->id,
            'payment_account_id' => $parent->id,
            'amount' => 1000,
        ]);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Main Bank',
                'parent_id' => $parent->id,
                'is_transaction' => true,
                'opening_balance' => 0,
            ])
            ->assertCreated()
            ->assertJsonPath('data.balance', 1000);

        $child = ChartOfAccount::find($response->json('data.id'));
        $parent->refresh();

        expect($parent->is_transaction)->toBeFalse()
            ->and((float) $parent->balance)->toBe(0.0)
            ->and($parent->journalLines()->count())->toBe(0)
            ->and($transaction->fresh()->payment_account_id)->toBe($child->id)
            ->and((float) $child->balance)->toBe(1000.0);

        $options = $this->actingAs($actor, 'sanctum')
            ->getJson('/api/ledger-accounts/options?is_transaction=1')
            ->assertOk()
            ->json('data');

        expect(collect($options)->pluck('id'))->not->toContain($parent->id)
            ->and(collect($options)->pluck('id'))->toContain($child->id);

        assertTrialBalanceBalanced();
        assertLedgerAuditClean();
    });

    it('demotes a zero-balance transaction parent without moving anything', function () {
        $actor = adminUser();
        $parent = ChartOfAccount::factory()->asset()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Sub', 'parent_id' => $parent->id, 'is_transaction' => true])
            ->assertCreated();

        expect($parent->fresh()->is_transaction)->toBeFalse();
    });

    it('rejects a non-transaction child under a parent holding a balance', function () {
        $actor = adminUser();
        $parent = ChartOfAccount::factory()->asset()->create(['opening_balance' => 100]);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Sub', 'parent_id' => $parent->id, 'is_transaction' => false])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['is_transaction']]);
    });

    it('rejects an opening balance on the new child when the parent already holds one', function () {
        $actor = adminUser();
        $parent = ChartOfAccount::factory()->asset()->create(['opening_balance' => 100]);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Sub',
                'parent_id' => $parent->id,
                'is_transaction' => true,
                'opening_balance' => 50,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['opening_balance']]);
    });

    it('moves a pending opening balance to the child and posts it once on approval', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();
        $parent = ChartOfAccount::factory()->asset()->pending()->create(['opening_balance' => 750]);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Inherited Opening',
                'parent_id' => $parent->id,
                'is_transaction' => true,
                'opening_balance' => 0,
            ])
            ->assertCreated();

        $child = ChartOfAccount::find($response->json('data.id'));
        $parent->refresh();

        expect($parent->is_transaction)->toBeFalse()
            ->and((float) $parent->opening_balance)->toBe(0.0)
            ->and((float) $child->opening_balance)->toBe(750.0);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/ledger-accounts/{$child->id}/approve")
            ->assertOk();

        expect(AccountTransaction::query()->whereMorphedTo('source', $child)->count())->toBe(1)
            ->and((float) $child->fresh()->balance)->toBe(750.0);

        assertLedgerAuditClean();
    });

    it('moves a posted opening-balance entry to the child without posting it twice', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();

        $parentId = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Posted Opening Parent',
                'account_number' => '9933',
                'account_type_id' => AccountType::ASSET,
                'is_transaction' => true,
                'opening_balance' => 500,
            ])
            ->assertCreated()
            ->json('data.id');
        approvePending();

        $parent = ChartOfAccount::find($parentId);

        $response = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Posted Opening Child',
                'parent_id' => $parent->id,
                'is_transaction' => true,
                'opening_balance' => 0,
            ])
            ->assertCreated();

        $child = ChartOfAccount::find($response->json('data.id'));
        $parent->refresh();

        expect($parent->is_transaction)->toBeFalse()
            ->and((float) $parent->opening_balance)->toBe(0.0)
            ->and($parent->journalLines()->count())->toBe(0)
            ->and((float) $child->opening_balance)->toBe(500.0)
            ->and((float) $child->balance)->toBe(500.0)
            ->and(AccountTransaction::query()->whereMorphedTo('source', $child)->count())->toBe(1);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/ledger-accounts/{$child->id}/approve")
            ->assertOk();

        expect(AccountTransaction::query()->whereMorphedTo('source', $child)->count())->toBe(1)
            ->and((float) $child->fresh()->balance)->toBe(500.0);

        assertLedgerAuditClean();
    });

    it('treats an account with children as unable to receive entries even with a stale flag', function () {
        $parent = ChartOfAccount::factory()->asset()->create(['is_transaction' => true]);
        ChartOfAccount::factory()->asset()->create(['parent_id' => $parent->id]);

        expect($parent->fresh()->canReceiveEntries())->toBeFalse();
    });
});

describe('automated accounts', function () {
    it('auto-approves an automated child and posts its inherited pending opening balance once', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();
        $parent = ChartOfAccount::where('account_number', '1110')->firstOrFail();
        $parent->forceFill(['opening_balance' => 750, 'approved_by' => null, 'approved_at' => null])->save();

        $childId = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', [
                'name' => 'Petty Cash Box',
                'parent_id' => $parent->id,
                'is_transaction' => true,
                'opening_balance' => 0,
            ])
            ->assertCreated()
            ->json('data.id');

        $child = ChartOfAccount::findOrFail($childId);

        expect($child->automated_key)->toBe('petty_cash')
            ->and($child->isApproved())->toBeTrue()
            ->and((float) $child->opening_balance)->toBe(750.0)
            ->and((float) $child->balance)->toBe(750.0)
            ->and(AccountTransaction::query()->whereMorphedTo('source', $child)->count())->toBe(1);

        assertLedgerAuditClean();
    });

    it('keeps an automated account approved when it is edited', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();
        $pettyCash = ChartOfAccount::where('account_number', '1110')->firstOrFail();

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/ledger-accounts/{$pettyCash->id}", ['name' => 'Cash Box'])
            ->assertOk();

        expect($pettyCash->fresh()->name)->toBe('Cash Box')
            ->and($pettyCash->fresh()->isApproved())->toBeTrue();
    });
});

describe('destroy', function () {
    it('deletes an account with no transactions', function () {
        $actor = adminUser();
        $account = ChartOfAccount::factory()->create();

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/ledger-accounts/{$account->id}")
            ->assertOk();

        $this->assertSoftDeleted('chart_of_accounts', ['id' => $account->id]);
    });

    it('rejects deleting an account referenced by a transaction', function () {
        $actor = adminUser();
        $expenseAccount = ChartOfAccount::factory()->expense()->create();
        IncomeExpenseTransaction::factory()->create(['income_expense_account_id' => $expenseAccount->id]);

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/ledger-accounts/{$expenseAccount->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('chart_of_accounts', ['id' => $expenseAccount->id, 'deleted_at' => null]);
    });

    it('rejects deleting an account used as a supplier transaction offset account', function () {
        $actor = adminUser();
        $account = ChartOfAccount::factory()->expense()->create();
        SupplierTransaction::factory()->create(['transaction_type' => 'Purchase', 'debit' => 0, 'credit' => 100, 'offset_account_id' => $account->id]);

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/ledger-accounts/{$account->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('chart_of_accounts', ['id' => $account->id, 'deleted_at' => null]);
    });

    it('rejects deleting an account referenced by a pending sale', function () {
        $actor = adminUser();
        $cashAccount = ChartOfAccount::factory()->asset()->create();
        $revenueAccount = ChartOfAccount::factory()->revenue()->create();
        Sale::factory()->pending()->create([
            'debit_account_id' => $cashAccount->id,
            'credit_account_id' => $revenueAccount->id,
        ]);

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/ledger-accounts/{$cashAccount->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('chart_of_accounts', ['id' => $cashAccount->id, 'deleted_at' => null]);
    });

    it('rejects deleting an account that has child accounts', function () {
        $actor = adminUser();
        $parent = ChartOfAccount::factory()->asset()->group()->create();
        ChartOfAccount::factory()->asset()->create(['parent_id' => $parent->id]);

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/ledger-accounts/{$parent->id}")
            ->assertStatus(422);
    });

    it('deletes an account whose only entry is its opening balance and reverses that entry', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();

        $id = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/ledger-accounts', ['name' => 'Advance Received from Customer', 'account_type_id' => AccountType::LIABILITY, 'is_transaction' => true, 'opening_balance' => 20000])
            ->json('data.id');
        approvePending();

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/ledger-accounts/{$id}")
            ->assertOk();

        $account = ChartOfAccount::withTrashed()->find($id);
        $entries = AccountTransaction::query()->whereMorphedTo('source', $account)->get();

        $this->assertSoftDeleted('chart_of_accounts', ['id' => $id]);
        expect($entries)->toHaveCount(2)
            ->and($entries->last()->reversal_of_id)->toBe($entries->first()->id)
            ->and($account->balance)->toBe(0.0)
            ->and(ChartOfAccount::where('account_number', '3110')->first()->balance)->toBe(0.0);
    });

    it('rejects deleting an account with journal lines beyond its opening balance', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $actor = adminUser();
        $account = ChartOfAccount::factory()->liability()->create();
        $equity = ChartOfAccount::where('account_number', '3110')->first();

        app(LedgerPostingService::class)->post(null, ['date' => today()->toDateString()], [
            ['account_id' => $equity->id, 'debit' => 100],
            ['account_id' => $account->id, 'credit' => 100],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/ledger-accounts/{$account->id}")
            ->assertStatus(422);
    });

    it('rejects deleting a predefined account', function () {
        $actor = adminUser();
        $account = ChartOfAccount::factory()->predefined()->create();

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/ledger-accounts/{$account->id}")
            ->assertStatus(422);
    });
});

describe('seeder', function () {
    it('seeds the predefined chart idempotently with a parent/child hierarchy', function () {
        $this->seed(ChartOfAccountSeeder::class);
        $this->seed(ChartOfAccountSeeder::class);

        $cash = ChartOfAccount::where('account_number', '1110')->first();

        expect(ChartOfAccount::count())->toBe(112)
            ->and(ChartOfAccount::where('is_predefined', true)->where('active_status', true)->count())->toBe(45)
            ->and(ChartOfAccount::where('is_predefined', true)->where('active_status', false)->count())->toBe(67)
            ->and($cash->parent->account_number)->toBe('1100')
            ->and($cash->sibling_level)->toBe(2)
            ->and($cash->is_transaction)->toBeTrue()
            ->and($cash->parent->is_transaction)->toBeFalse();
    });

    it('does not overwrite existing accounts when re-seeded', function () {
        $this->seed(ChartOfAccountSeeder::class);

        $account = ChartOfAccount::where('account_number', '1110')->firstOrFail();
        $account->forceFill([
            'name' => 'Custom Petty Cash',
            'active_status' => false,
            'approved_at' => null,
        ])->save();

        $this->seed(ChartOfAccountSeeder::class);

        $account->refresh();

        expect($account->name)->toBe('Custom Petty Cash')
            ->and($account->active_status)->toBeFalse()
            ->and($account->approved_at)->toBeNull();
    });

    it('seeds every account used by automatic postings as an approved transaction account', function () {
        $this->seed(ChartOfAccountSeeder::class);

        $accountNumbers = [
            LedgerPostingService::PETTY_CASH_NUMBER,
            LedgerPostingService::BANK_ACCOUNTS_NUMBER,
            LedgerPostingService::ACCOUNTS_RECEIVABLE_NUMBER,
            LedgerPostingService::INVENTORY_NUMBER,
            LedgerPostingService::EMPLOYEE_ADVANCE_NUMBER,
            LedgerPostingService::ACCOUNTS_PAYABLE_NUMBER,
            LedgerPostingService::SALARY_PAYABLE_NUMBER,
            LedgerPostingService::CAPITAL_NUMBER,
            LedgerPostingService::SALES_REVENUE_NUMBER,
            LedgerPostingService::PURCHASE_NUMBER,
            LedgerPostingService::SALARY_EXPENSE_NUMBER,
            LedgerPostingService::BANK_CHARGES_NUMBER,
        ];

        foreach ($accountNumbers as $accountNumber) {
            $account = ChartOfAccount::where('account_number', $accountNumber)->first();

            expect($account)->not->toBeNull()
                ->and($account->is_predefined)->toBeTrue()
                ->and($account->is_transaction)->toBeTrue()
                ->and($account->active_status)->toBeTrue()
                ->and($account->isApproved())->toBeTrue();
        }
    });
});
