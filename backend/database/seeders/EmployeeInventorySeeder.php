<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\InventoryWarehouse;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EmployeeInventorySeeder extends Seeder
{
    public function run(): void
    {
        $employee = Employee::query()->where('employee_code', 'EMP-08')->first();
        $itemId = DB::table('item_names')->orderBy('item_id')->value('item_id');

        if (! $employee || ! $itemId) {
            $this->command?->warn('Skipping employee inventory: run EmployeeInfoSeeder and ItemSeeder first.');

            return;
        }

        $warehouseId = DB::table('inventory_warehouses')->orderBy('id')->value('id');

        if (! $warehouseId) {
            $warehouse = InventoryWarehouse::query()->firstOrCreate(
                ['warehouse_code' => 'MAIN'],
                [
                    'name' => 'Main Store',
                    'warehouse_type' => InventoryWarehouse::TYPE_CENTER,
                    'status' => true,
                    'created_by' => User::query()->oldest('id')->value('id'),
                ],
            );

            $warehouseId = $warehouse->id;
        }

        // Demo record only: does not change inventory_stocks or create stock ledger transactions.
        DB::table('employee_inventory')->updateOrInsert(
            ['employee_id' => $employee->id, 'item_id' => $itemId, 'issue_date' => '2026-02-01'],
            [
                'warehouse_id' => $warehouseId, 'quantity' => 1, 'condition' => 'good',
                'remarks' => 'Demo issue only; not posted to stock.', 'updated_at' => now(),
            ]
        );
    }
}
