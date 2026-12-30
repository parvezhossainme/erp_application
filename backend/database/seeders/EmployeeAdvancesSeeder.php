<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\User;
use App\Services\EmployeeAdvanceService;
use App\Services\LedgerPostingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

class EmployeeAdvancesSeeder extends Seeder
{
    public function run(): void
    {
        $employee = Employee::query()->where('employee_code', 'EMP-07')->first();
        if (! $employee) {
            $this->command?->warn('Skipping advances: run EmployeeInfoSeeder first (EMP-07 missing).');

            return;
        }

        $this->call(ChartOfAccountSeeder::class);

        $admin = User::query()->where('email', env('SUPER_ADMIN_EMAIL', 'superadmin@example.com'))->first()
            ?? User::query()->oldest('id')->first();
        if ($admin) {
            Auth::login($admin);
        }

        $pettyCash = ChartOfAccount::query()->where('account_number', LedgerPostingService::PETTY_CASH_NUMBER)->first();
        if (! $pettyCash) {
            $this->command?->warn('Skipping advances: Petty Cash account is missing.');

            return;
        }

        $exists = EmployeeAdvance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('advance_date', '2026-01-15')
            ->where('purpose', 'Demo advance')
            ->exists();

        if (! $exists) {
            app(EmployeeAdvanceService::class)->create([
                'employee_id' => $employee->id,
                'payment_account_id' => $pettyCash->id,
                'advance_date' => '2026-01-15',
                'amount' => 12000,
                'installment_count' => 6,
                'installment_amount' => 2000,
                'deduction_start_month' => '2026-02',
                'purpose' => 'Demo advance',
                'remarks' => 'Demo only; not an actual disbursement.',
            ]);
        }

        if ($admin) {
            Auth::logout();
        }
    }
}
