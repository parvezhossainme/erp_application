<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductionSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed a fresh production database with only the data the application
     * needs to operate: access control, production users, the predefined
     * chart of accounts, reference lookups and default settings.
     *
     * Run with: php artisan migrate:fresh --seed --seeder=Database\Seeders\ProductionSeeder --force
     */
    public function run(): void
    {
        DB::transaction(function () {
            $this->call(PermissionSeeder::class);
            $this->call(RoleSeeder::class);
            $this->call(ProductionUserSeeder::class);
            $this->call(ChartOfAccountSeeder::class);

            $this->call(DivisionSeeder::class);
            $this->call(DistrictSeeder::class);
            $this->call(UpazilaSeeder::class);
            $this->call(UnionSeeder::class);
            $this->call(PourashavaSeeder::class);

            $this->call(DepartmentsSeeder::class);
            $this->call(DesignationsSeeder::class);
            $this->call(ItemUnitSeeder::class);
            $this->call(AttendanceSettingsSeeder::class);
            $this->call(QuotationTermSeeder::class);
            $this->call(CompanyProfileSeeder::class);
        });
    }
}
