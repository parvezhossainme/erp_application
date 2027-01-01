<?php

use App\Models\AccountType;
use App\Models\ChartOfAccount;
use App\Models\CompanySetting;
use App\Models\ConcernCompany;
use App\Models\User;
use App\Services\LedgerPostingService;
use App\Support\CacheVersion;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('caches company settings and branding and refreshes them after an update', function () {
    CompanySetting::factory()->create(['company_name' => 'Old Name']);

    $this->getJson('/api/branding')
        ->assertOk()
        ->assertJsonPath('data.company_name', 'Old Name');

    // A direct DB write bypasses model events, so the cached value is served.
    DB::table('company_settings')->update(['company_name' => 'Bypassed Name']);

    $this->getJson('/api/branding')
        ->assertOk()
        ->assertJsonPath('data.company_name', 'Old Name');

    $this->actingAs(adminUser(), 'sanctum')
        ->postJson('/api/settings', ['company_name' => 'New Name'])
        ->assertOk();

    $this->getJson('/api/branding')
        ->assertOk()
        ->assertJsonPath('data.company_name', 'New Name');

    $this->actingAs(adminUser(), 'sanctum')
        ->getJson('/api/settings')
        ->assertOk()
        ->assertJsonPath('data.company_name', 'New Name');
});

it('caches the concern company list and refreshes it after writes', function () {
    $actor = adminUser();
    ConcernCompany::query()->create(['name' => 'Alpha Co', 'is_active' => true]);

    $this->actingAs($actor, 'sanctum')
        ->getJson('/api/concern-companies?active=1')
        ->assertOk()
        ->assertJsonCount(1, 'data.concern_companies');

    $id = $this->actingAs($actor, 'sanctum')
        ->postJson('/api/concern-companies', ['name' => 'Beta Co', 'is_active' => true])
        ->assertStatus(201)
        ->json('data.id');

    $this->actingAs($actor, 'sanctum')
        ->getJson('/api/concern-companies?active=1')
        ->assertOk()
        ->assertJsonCount(2, 'data.concern_companies');

    $this->actingAs($actor, 'sanctum')
        ->putJson("/api/concern-companies/{$id}", ['name' => 'Beta Updated'])
        ->assertOk();

    $this->actingAs($actor, 'sanctum')
        ->getJson('/api/concern-companies?active=1')
        ->assertOk()
        ->assertJsonFragment(['name' => 'Beta Updated']);

    $this->actingAs($actor, 'sanctum')
        ->deleteJson("/api/concern-companies/{$id}")
        ->assertOk();

    $this->actingAs($actor, 'sanctum')
        ->getJson('/api/concern-companies?active=1')
        ->assertOk()
        ->assertJsonCount(1, 'data.concern_companies');
});

it('caches automated account settings and refreshes them after an update', function () {
    $this->seed(ChartOfAccountSeeder::class);
    $actor = adminUser();
    $revenue = ChartOfAccount::factory()->revenue()->create(['account_number' => '4199', 'name' => 'Other Sales']);

    $rows = $this->actingAs($actor, 'sanctum')
        ->getJson('/api/automated-accounts')
        ->assertOk()
        ->json('data');

    $accounts = collect($rows)->mapWithKeys(fn (array $row) => [$row['key'] => $row['account_id']])->all();
    $accounts['sales_revenue'] = $revenue->id;

    $this->actingAs($actor, 'sanctum')
        ->putJson('/api/automated-accounts', ['accounts' => $accounts])
        ->assertOk();

    $this->actingAs($actor, 'sanctum')
        ->getJson('/api/automated-accounts')
        ->assertOk()
        ->assertJsonPath('data.7.account_id', $revenue->id);
});

it('caches ledger account options and refreshes them after account writes', function () {
    $actor = adminUser();

    $before = $this->actingAs($actor, 'sanctum')
        ->getJson('/api/ledger-accounts/options?is_transaction=1')
        ->assertOk()
        ->json('data');

    $accountId = $this->actingAs($actor, 'sanctum')
        ->postJson('/api/ledger-accounts', [
            'name' => 'Fresh Asset',
            'account_type_id' => AccountType::ASSET,
            'is_transaction' => true,
        ])
        ->assertCreated()
        ->json('data.id');

    $afterCreate = $this->actingAs($actor, 'sanctum')
        ->getJson('/api/ledger-accounts/options?is_transaction=1')
        ->assertOk()
        ->json('data');

    expect(collect($before)->pluck('id'))->not->toContain($accountId)
        ->and(collect($afterCreate)->pluck('id'))->toContain($accountId);

    $this->actingAs($actor, 'sanctum')
        ->putJson("/api/ledger-accounts/{$accountId}", ['name' => 'Renamed Asset'])
        ->assertOk();

    $afterUpdate = $this->actingAs($actor, 'sanctum')
        ->getJson('/api/ledger-accounts/options?is_transaction=1')
        ->assertOk()
        ->json('data');

    expect(collect($afterUpdate)->firstWhere('id', $accountId)['name'])->toBe('Renamed Asset');

    $this->actingAs($actor, 'sanctum')
        ->deleteJson("/api/ledger-accounts/{$accountId}")
        ->assertOk();

    $afterDelete = $this->actingAs($actor, 'sanctum')
        ->getJson('/api/ledger-accounts/options?is_transaction=1')
        ->assertOk()
        ->json('data');

    expect(collect($afterDelete)->pluck('id'))->not->toContain($accountId);
});

it('caches ledger account children and refreshes their balance after a posting', function () {
    $this->seed(ChartOfAccountSeeder::class);
    $actor = adminUser();
    $asset = ChartOfAccount::factory()->asset()->create(['account_number' => '1999', 'name' => 'Cache Asset']);
    $counter = ChartOfAccount::factory()->expense()->create();

    $before = $this->actingAs($actor, 'sanctum')
        ->getJson('/api/ledger-accounts/children?account_type_id='.AccountType::ASSET)
        ->assertOk()
        ->json('data');

    expect((float) collect($before)->firstWhere('id', $asset->id)['balance'])->toBe(0.0);

    app(LedgerPostingService::class)->post(null, ['date' => today()->toDateString()], [
        ['account_id' => $asset->id, 'debit' => 100],
        ['account_id' => $counter->id, 'credit' => 100],
    ]);

    $after = $this->actingAs($actor, 'sanctum')
        ->getJson('/api/ledger-accounts/children?account_type_id='.AccountType::ASSET)
        ->assertOk()
        ->json('data');

    expect((float) collect($after)->firstWhere('id', $asset->id)['balance'])->toBe(100.0);
});

it('caches user roles and permissions and refreshes them after access changes', function () {
    $actor = adminUser();
    $user = User::factory()->create();
    $role = Role::create(['name' => 'Cashier', 'guard_name' => 'web']);
    $permission = Permission::findOrCreate('sales.view', 'web');

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('data.roles', [])
        ->assertJsonPath('data.permissions', []);

    $this->actingAs($actor, 'sanctum')
        ->postJson("/api/users/{$user->id}/roles", ['roles' => ['Cashier']])
        ->assertOk();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('data.roles', ['Cashier'])
        ->assertJsonPath('data.permissions', []);

    $this->actingAs($actor, 'sanctum')
        ->putJson("/api/roles/{$role->id}", ['permissions' => [$permission->name]])
        ->assertOk();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('data.roles', ['Cashier'])
        ->assertJsonPath('data.permissions', ['sales.view']);
});

it('warms the reference data caches from the artisan command', function () {
    $this->seed(ChartOfAccountSeeder::class);

    $this->artisan('app:cache-warm', ['--without-optimize' => true])
        ->assertExitCode(0);

    expect(Cache::get(CacheVersion::keyFor(CacheVersion::COMPANY_SETTINGS, 'current')))->not->toBeNull()
        ->and(Cache::get(CacheVersion::keyFor(CacheVersion::ACCOUNT_TYPES, 'all')))->not->toBeNull()
        ->and(Cache::get(CacheVersion::keyFor(CacheVersion::CONCERN_COMPANIES, 'active')))->not->toBeNull()
        ->and(Cache::get(CacheVersion::keyFor(
            CacheVersion::AUTOMATED_ACCOUNTS,
            'settings:'.CacheVersion::current(CacheVersion::ACCOUNT_TYPES),
        )))->not->toBeNull();
});
