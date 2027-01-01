<?php

use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\ItemCategory;
use App\Models\ItemName;
use App\Models\ItemSubCategory;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EmployeeAdvancesSeeder;
use Database\Seeders\EmployeeFilesSeeder;
use Database\Seeders\EmployeeInfoSeeder;
use Database\Seeders\EmployeeInventoryReturnsSeeder;
use Database\Seeders\EmployeeInventorySeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\EmpWorksSeeder;
use Database\Seeders\ItemSeeder;
use Database\Seeders\WorkOrderSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('seeds the demo items idempotently with a linked unit', function () {
    adminUser();

    $this->seed(ItemSeeder::class);
    $this->seed(ItemSeeder::class);

    expect(ItemName::count())->toBe(4)
        ->and(ItemName::query()->whereNull('unit_id')->count())->toBe(0)
        ->and(ItemCategory::count())->toBe(4)
        ->and(ItemSubCategory::count())->toBe(4);
});

it('runs the legacy demo seeder chain idempotently', function () {
    $privateDisk = config('filesystems.uploads.private_disk', 'local');
    Storage::fake($privateDisk);

    adminUser();

    $this->seed(CustomerSeeder::class);
    $this->seed(WorkOrderSeeder::class);
    $this->seed(WorkOrderSeeder::class);

    $seededWorkOrders = WorkOrder::query()
        ->whereIn('work_order_no', ['WO-2026-001', 'WO-2026-002'])
        ->with('quotation.concernCompany')
        ->get();

    expect($seededWorkOrders)->toHaveCount(2)
        ->and($seededWorkOrders->every(fn (WorkOrder $wo) => $wo->quotation_id !== null
            && $wo->concern_company_id !== null
            && $wo->concern_company_id === $wo->quotation?->concern_company_id
            && filled($wo->quotation?->signature_by)
            && ! empty($wo->quotation?->concernCompany?->signature_by)))->toBeTrue();

    $workOrder = $seededWorkOrders->first();
    $workOrder->update(['quotation_id' => null, 'concern_company_id' => null]);
    $this->seed(WorkOrderSeeder::class);

    expect($workOrder->refresh()->quotation_id)->not->toBeNull()
        ->and($workOrder->concern_company_id)->not->toBeNull();

    $this->seed(EmployeeInfoSeeder::class);
    $this->seed(EmployeeInfoSeeder::class);
    $this->seed(EmpWorksSeeder::class);
    $this->seed(EmployeeFilesSeeder::class);
    $this->seed(EmployeeFilesSeeder::class);
    $this->seed(EmployeeAdvancesSeeder::class);
    $this->seed(EmployeeAdvancesSeeder::class);
    $this->seed(ItemSeeder::class);
    $this->seed(EmployeeInventorySeeder::class);
    $this->seed(EmployeeInventoryReturnsSeeder::class);
    $this->seed(EmployeeInventoryReturnsSeeder::class);

    expect(Employee::query()->whereIn('employee_code', ['EMP-07', 'EMP-08', 'EMP-09'])->count())->toBe(3)
        ->and(DB::table('emp_works')->count())->toBe(3)
        ->and(DB::table('employee_files')->count())->toBe(1)
        ->and(Storage::disk($privateDisk)->exists('employee-documents/demo-emp-07-note.txt'))->toBeTrue()
        ->and(EmployeeAdvance::count())->toBe(1)
        ->and(DB::table('employee_inventory')->count())->toBe(1)
        ->and(DB::table('employee_inventory_returns')->count())->toBe(1);

    assertActiveEntryLines(EmployeeAdvance::first(), ['1191' => [12000, 0], '1110' => [0, 12000]]);
    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('backfills missing quotation links for existing work orders', function () {
    adminUser();
    $this->seed(CustomerSeeder::class);

    $customer = Customer::query()->where('email', 'info1@abccorp.com')->firstOrFail();
    $workOrder = WorkOrder::factory()->for($customer)->create([
        'work_order_no' => 'WO-LEGACY-001',
        'status' => 'Pending',
        'total_amount' => 1234.50,
    ]);

    expect($workOrder->quotation_id)->toBeNull()
        ->and($workOrder->concern_company_id)->toBeNull();

    $this->seed(WorkOrderSeeder::class);

    $workOrder->refresh();
    $quotation = $workOrder->quotation;

    expect($workOrder->quotation_id)->not->toBeNull()
        ->and($workOrder->concern_company_id)->not->toBeNull()
        ->and($quotation)->not->toBeNull()
        ->and($quotation->invoice_number)->toBe('WO-LEGACY-001-Q')
        ->and($quotation->concern_company_id)->toBe($workOrder->concern_company_id)
        ->and($quotation->signature_by)->not->toBeEmpty()
        ->and($quotation->items()->count())->toBe(1);
});

it('seeds the base database seeders idempotently', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::role('Super Admin')->exists())->toBeTrue()
        ->and(ChartOfAccount::query()->count())->toBeGreaterThan(0)
        ->and(ChartOfAccount::query()->where('account_number', '2110')->exists())->toBeTrue();
});

it('runs the EmployeeSeeder idempotently', function () {
    adminUser();

    $this->seed(EmployeeSeeder::class);
    $this->seed(EmployeeSeeder::class);

    expect(Employee::query()->where('employee_code', 'like', 'EMP-20%')->count())->toBe(15)
        ->and(DB::table('emp_works')->whereDate('salary_month', '2026-09-01')->count())->toBe(15);
});
