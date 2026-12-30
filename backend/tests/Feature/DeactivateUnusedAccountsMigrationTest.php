<?php

use App\Models\ChartOfAccount;
use Database\Seeders\ChartOfAccountSeeder;

it('deactivates the 67 unused predefined accounts, removes the duplicate Petty Cash account and renames Cash in Hand, and is idempotent', function () {
    $this->seed(ChartOfAccountSeeder::class);

    // Simulate the old chart: 1110 named Cash in Hand and a duplicate predefined 1120 Petty Cash.
    $cash = ChartOfAccount::where('account_number', '1110')->firstOrFail();
    $cash->update(['name' => 'Cash in Hand']);
    $duplicate = ChartOfAccount::factory()->asset()->predefined()->create([
        'account_number' => '1120',
        'name' => 'Petty Cash',
        'parent_id' => $cash->parent_id,
    ]);

    // Simulate the pre-migration state where every predefined account was active.
    ChartOfAccount::where('is_predefined', true)->update(['active_status' => true]);
    $custom = ChartOfAccount::factory()->create(['account_number' => '9999', 'active_status' => true, 'is_predefined' => false]);

    $migration = require database_path('migrations/2026_12_27_000001_deactivate_unused_predefined_accounts.php');
    $migration->up();
    $migration->up();

    expect(ChartOfAccount::where('is_predefined', true)->where('active_status', true)->count())->toBe(45)
        ->and(ChartOfAccount::where('is_predefined', true)->where('active_status', false)->count())->toBe(67)
        ->and($cash->fresh()->name)->toBe('Petty Cash')
        ->and(ChartOfAccount::withTrashed()->find($duplicate->id)->deleted_at)->not->toBeNull()
        ->and(ChartOfAccount::find($duplicate->id))->toBeNull()
        ->and($custom->fresh()->active_status)->toBeTrue();

    $migration->down();

    expect(ChartOfAccount::where('is_predefined', true)->where('active_status', true)->count())->toBe(113)
        ->and($cash->fresh()->name)->toBe('Cash in Hand')
        ->and(ChartOfAccount::find($duplicate->id))->not->toBeNull()
        ->and($custom->fresh()->active_status)->toBeTrue();
});
