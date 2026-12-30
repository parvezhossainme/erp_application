<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Designation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EmployeeInfoSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['code' => 'EMP-07', 'name' => 'Demo Employee One', 'department' => 'Operations', 'designation' => 'Supervisor'],
            ['code' => 'EMP-08', 'name' => 'Demo Employee Two', 'department' => 'Store & Inventory', 'designation' => 'Store Keeper'],
            ['code' => 'EMP-09', 'name' => 'Demo Employee Three', 'department' => 'Accounts', 'designation' => 'Accountant'],
        ];

        foreach ($rows as $row) {
            $department = Department::firstOrCreate(
                ['name' => $row['department']],
                ['description' => $row['department'].' department', 'status' => true],
            );

            $designation = Designation::firstOrCreate(
                ['name' => $row['designation']],
                ['description' => $row['designation'], 'status' => true],
            );

            $data = [
                'name' => $row['name'],
                'joining_date' => '2026-01-01',
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'employment_type' => 'Permanent',
                'status' => 'Active',
                'updated_at' => now(),
            ];

            if (DB::table('employee_info')->where('employee_code', $row['code'])->exists()) {
                DB::table('employee_info')->where('employee_code', $row['code'])->update($data);
            } else {
                DB::table('employee_info')->insert([
                    'employee_code' => $row['code'],
                    ...$data,
                    'created_at' => now(),
                ]);
            }
        }
    }
}
