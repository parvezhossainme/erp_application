<?php

use App\Models\ChartOfAccount;
use Database\Seeders\ChartOfAccountSeeder;

it('deactivates the 68 unused predefined accounts and is idempotent', function () {
    $this->seed(ChartOfAccountSeeder::class);

    // Simulate the pre-migration state where every predefined account was active.
    ChartOfAccount::where('is_predefined', true)->update(['active_status' => true]);
    $custom = ChartOfAccount::factory()->create(['account_number' => '9999', 'active_status' => true, 'is_predefined' => false]);

    $migration = require database_path('migrations/2026_12_27_000001_deactivate_unused_predefined_accounts.php');
    $migration->up();
    $migration->up();

    expect(ChartOfAccount::where('is_predefined', true)->where('active_status', true)->count())->toBe(45)
        ->and(ChartOfAccount::where('is_predefined', true)->where('active_status', false)->count())->toBe(68)
        ->and($custom->fresh()->active_status)->toBeTrue();

    $migration->down();

    expect(ChartOfAccount::where('is_predefined', true)->where('active_status', true)->count())->toBe(113)
        ->and($custom->fresh()->active_status)->toBeTrue();
});
