<?php

use App\Models\AttendanceHoliday;
use App\Models\CompanySetting;
use App\Models\ConcernCompany;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AutomatedAccountService;
use Database\Seeders\ProductionSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

function clearProductionSeederEnvironment(): void
{
    foreach ([
        'SUPER_ADMIN_EMAIL', 'SUPER_ADMIN_PASSWORD', 'SUPER_ADMIN_NAME',
        'ADMIN_EMAIL', 'ADMIN_PASSWORD', 'ADMIN_NAME',
        'MD_EMAIL', 'MD_PASSWORD', 'MD_NAME',
        'ACCOUNTS_OFFICER_EMAIL', 'ACCOUNTS_OFFICER_PASSWORD', 'ACCOUNTS_OFFICER_NAME',
        'OPERATOR_ONE_EMAIL', 'OPERATOR_ONE_PASSWORD', 'OPERATOR_ONE_NAME',
        'OPERATOR_TWO_EMAIL', 'OPERATOR_TWO_PASSWORD', 'OPERATOR_TWO_NAME',
        'SEED_ROTATE_PASSWORDS',
    ] as $key) {
        putenv($key);
        unset($_ENV[$key], $_SERVER[$key]);
    }
}

function setProductionSeederEnv(string $key, string $value): void
{
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

function configureProductionSeederEnvironment(): void
{
    setProductionSeederEnv('SEED_ROTATE_PASSWORDS', 'false');
    setProductionSeederEnv('SUPER_ADMIN_EMAIL', 'owner@example.test');
    setProductionSeederEnv('SUPER_ADMIN_PASSWORD', 'owner-strong-password');
    setProductionSeederEnv('ADMIN_EMAIL', 'fahim@example.test');
    setProductionSeederEnv('ADMIN_PASSWORD', 'fahim-strong-password');
    setProductionSeederEnv('MD_NAME', 'Managing Director');
    setProductionSeederEnv('MD_EMAIL', 'md@example.test');
    setProductionSeederEnv('MD_PASSWORD', 'md-strong-password');
    setProductionSeederEnv('ACCOUNTS_OFFICER_NAME', 'Accounts Officer');
    setProductionSeederEnv('ACCOUNTS_OFFICER_EMAIL', 'accounts@example.test');
    setProductionSeederEnv('ACCOUNTS_OFFICER_PASSWORD', 'accounts-strong-password');
    setProductionSeederEnv('OPERATOR_ONE_NAME', 'Operator One');
    setProductionSeederEnv('OPERATOR_ONE_EMAIL', 'operator1@example.test');
    setProductionSeederEnv('OPERATOR_ONE_PASSWORD', 'operator-one-strong');
    setProductionSeederEnv('OPERATOR_TWO_NAME', 'Operator Two');
    setProductionSeederEnv('OPERATOR_TWO_EMAIL', 'operator2@example.test');
    setProductionSeederEnv('OPERATOR_TWO_PASSWORD', 'operator-two-strong');
}

beforeEach(function () {
    clearProductionSeederEnvironment();
    configureProductionSeederEnvironment();
});

afterEach(fn () => clearProductionSeederEnvironment());

it('seeds only the data needed for production', function () {
    $this->seed(ProductionSeeder::class);

    expect(User::count())->toBe(6)
        ->and(Role::count())->toBe(5)
        ->and(DB::table('permissions')->count())->toBeGreaterThan(0)
        ->and(DB::table('chart_of_accounts')->where('is_predefined', true)->count())->toBeGreaterThan(0)
        ->and(DB::table('chart_of_accounts')->whereNotNull('automated_key')->count())->toBe(count(AutomatedAccountService::DEFINITIONS))
        ->and(DB::table('divisions')->count())->toBe(8)
        ->and(DB::table('districts')->count())->toBeGreaterThan(0)
        ->and(DB::table('upazilas')->count())->toBeGreaterThan(0)
        ->and(DB::table('unions')->count())->toBeGreaterThan(0)
        ->and(DB::table('departments')->count())->toBe(8)
        ->and(DB::table('designations')->count())->toBe(8)
        ->and(DB::table('inventory_units')->count())->toBe(12)
        ->and(DB::table('attendance_settings')->count())->toBe(1)
        ->and(DB::table('attendance_shifts')->count())->toBe(1)
        ->and(DB::table('quotation_terms')->count())->toBe(8)
        ->and(CompanySetting::count())->toBe(1)
        ->and(CompanySetting::sole()->company_name)->toBe('SN ENGINEERING WORKS');

    expect(ConcernCompany::count())->toBe(0)
        ->and(AttendanceHoliday::count())->toBe(0)
        ->and(Customer::count())->toBe(0)
        ->and(Supplier::count())->toBe(0)
        ->and(Product::count())->toBe(0)
        ->and(Employee::count())->toBe(0)
        ->and(Quotation::count())->toBe(0)
        ->and(WorkOrder::count())->toBe(0)
        ->and(Sale::count())->toBe(0)
        ->and(Purchase::count())->toBe(0);
});
