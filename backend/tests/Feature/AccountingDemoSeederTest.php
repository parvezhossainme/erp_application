<?php

use App\Models\AccountTransaction;
use App\Models\CashWithdraw;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\FundTransfer;
use App\Models\IncomeExpenseTransaction;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\AccountReportService;
use Database\Seeders\AccountingDemoSeeder;

it('seeds demo data for every accounting module and can be run twice', function () {
    adminUser();

    $this->seed(AccountingDemoSeeder::class);
    $this->seed(AccountingDemoSeeder::class);

    expect(Product::query()->where('code', 'like', 'ACC-P-%')->count())->toBe(5)
        ->and(Customer::query()->where('email', 'like', 'acc.demo.customer%@example.com')->count())->toBe(3)
        ->and(Supplier::query()->where('email', 'like', 'acc.demo.supplier%@example.com')->count())->toBe(3)
        ->and(Sale::query()->count())->toBe(3)
        ->and(Purchase::query()->count())->toBe(2)
        ->and(SupplierPayment::query()->count())->toBe(2)
        ->and(IncomeExpenseTransaction::query()->count())->toBe(7)
        ->and(FundTransfer::query()->count())->toBe(1)
        ->and(CashWithdraw::query()->count())->toBe(1)
        ->and(Sale::whereNull('approved_at')->count())->toBe(0)
        ->and(Purchase::whereNull('approved_at')->count())->toBe(0)
        ->and(SupplierPayment::whereNull('approved_at')->count())->toBe(0)
        ->and(IncomeExpenseTransaction::whereNull('approved_at')->count())->toBe(0)
        ->and(FundTransfer::whereNull('approved_at')->count())->toBe(0)
        ->and(CashWithdraw::whereNull('approved_at')->count())->toBe(0)
        ->and(AccountTransaction::query()->count())->toBeGreaterThan(0);

    $demoBank = ChartOfAccount::query()->where('name', 'Demo Bank')->firstOrFail();

    expect(ledgerBalance('1110'))->not->toBe(0.0)
        ->and(ledgerBalance($demoBank->account_number))->not->toBe(0.0)
        ->and(ledgerBalance('1150'))->not->toBe(0.0)
        ->and(ledgerBalance('2110'))->not->toBe(0.0)
        ->and(ledgerBalance('1170'))->not->toBe(0.0)
        ->and(ledgerBalance('4110'))->not->toBe(0.0)
        ->and(ledgerBalance('4120'))->not->toBe(0.0)
        ->and(ledgerBalance('4240'))->not->toBe(0.0)
        ->and(ledgerBalance('5220'))->not->toBe(0.0)
        ->and(ledgerBalance('5310'))->not->toBe(0.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();

    $summary = app(AccountReportService::class)->dashboardSummary();

    expect($summary['accounts_balance'])
        ->toBe(round(array_sum(array_column($summary['accounts'], 'balance')), 2));
});
