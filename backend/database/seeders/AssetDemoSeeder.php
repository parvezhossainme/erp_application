<?php

namespace Database\Seeders;

use App\Models\MaterialRequest;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Seeds a complete, internally consistent demo across every Asset screen:
 * setup data, procurement, stock, asset register, custody and disposals.
 *
 * This is opt-in demo data; it is not called by DatabaseSeeder.
 *
 * Run with: php artisan db:seed --class=AssetDemoSeeder
 */
class AssetDemoSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()
            ->where('email', env('SUPER_ADMIN_EMAIL', 'superadmin@example.com'))
            ->first()
            ?? User::query()->oldest('id')->first();

        if (! $admin) {
            throw new RuntimeException('AssetDemoSeeder needs at least one user. Seed the application first.');
        }

        $previousUser = Auth::user();
        Auth::login($admin);

        try {
            DB::transaction(function () {
                $this->call(AssetSetupSeeder::class);

                if ($this->workflowAlreadySeeded()) {
                    $this->command?->warn('Asset demo workflows already exist, skipping procurement and operations.');

                    return;
                }

                $this->call(AssetProcurementSeeder::class);
                $this->call(AssetOperationsSeeder::class);
            });
        } finally {
            if ($previousUser) {
                Auth::setUser($previousUser);
            } else {
                Auth::logout();
            }
        }

        $this->command?->info('Asset demo data seeded.');
    }

    private function workflowAlreadySeeded(): bool
    {
        return MaterialRequest::query()
            ->where('remarks', 'like', '%'.AssetSetupSeeder::MARKER.'%')
            ->exists();
    }
}
