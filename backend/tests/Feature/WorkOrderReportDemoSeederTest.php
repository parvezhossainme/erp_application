<?php

use App\Models\ChartOfAccount;
use App\Models\ConcernCompany;
use App\Models\IncomeExpenseTransaction;
use App\Models\Purchase;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\WorkOrder;
use App\Services\AccountReportService;
use Database\Seeders\AccountingDemoSeeder;
use Database\Seeders\WorkOrderReportDemoSeeder;

it('seeds work order reports with linked quotations, activity and quotation_for', function () {
    adminUser();

    $this->seed(WorkOrderReportDemoSeeder::class);
    $this->seed(WorkOrderReportDemoSeeder::class);

    $companies = ConcernCompany::query()
        ->whereIn('name', ['Innovative Engineering', 'Green Traders'])
        ->get();

    expect($companies)->toHaveCount(2);

    foreach ($companies as $company) {
        expect($company->code)->not->toBeEmpty()
            ->and($company->email)->not->toBeEmpty()
            ->and($company->phone)->not->toBeEmpty()
            ->and($company->address)->not->toBeEmpty()
            ->and($company->logo)->not->toBeEmpty()
            ->and($company->company_setting_id)->not->toBeNull()
            ->and($company->sort_order)->toBeGreaterThan(0);
    }

    expect(WorkOrder::where('work_order_no', 'like', 'WO-DEMO-%')->count())->toBe(3)
        ->and(Quotation::where('invoice_number', 'like', 'WO-DEMO-Q-%')->count())->toBe(3)
        ->and(Sale::where('invoice_number', 'like', 'WO-DEMO-SINV-%')->count())->toBe(3)
        ->and(Purchase::where('invoice_number', 'like', 'WO-DEMO-PINV-%')->count())->toBe(3)
        ->and(IncomeExpenseTransaction::where('reference_no', 'like', 'WO-DEMO-EXP-%')->count())->toBe(3)
        ->and(IncomeExpenseTransaction::where('reference_no', 'like', 'WO-DEMO-INC-%')->count())->toBe(2)
        ->and(WorkOrder::where('work_order_no', 'like', 'WO-DEMO-%')->whereNull('approved_at')->count())->toBe(0);

    $service = app(AccountReportService::class);

    $collections = $service->workOrderCollections(null, null, null, null);

    expect($collections['rows'])->toHaveCount(3)
        ->and(collect($collections['rows'])->pluck('quotation_for')->all())
        ->toBe(['Innovative Engineering', 'Green Traders', 'Innovative Engineering'])
        ->and($collections['rows'][0]['billed_amount'])->toBe(80000.0)
        ->and($collections['rows'][0]['collected_amount'])->toBe(40000.0)
        ->and($collections['rows'][0]['due_amount'])->toBe(80000.0)
        ->and($collections['rows'][1]['due_amount'])->toBe(0.0)
        ->and($collections['rows'][2]['due_amount'])->toBe(60000.0);

    $profitability = $service->workOrderProfitability(null, null, null, null);

    expect($profitability['rows'])->toHaveCount(3)
        ->and($profitability['rows'][0]['quotation_for'])->toBe('Innovative Engineering')
        ->and($profitability['rows'][0]['profit_amount'])->toBe(47000.0)
        ->and($profitability['rows'][1]['profit_amount'])->toBe(45000.0)
        ->and($profitability['rows'][2]['profit_amount'])->toBe(36000.0);

    $workOrder = WorkOrder::where('work_order_no', 'WO-DEMO-001')->firstOrFail();
    $quotation = Quotation::where('invoice_number', 'WO-DEMO-Q-001')->firstOrFail();

    expect($quotation->signature_by)->not->toBeEmpty()
        ->and($quotation->concern_company_id)->not->toBeNull()
        ->and($workOrder->concern_company_id)->toBe($quotation->concern_company_id);

    $details = $service->workOrderDetails($workOrder, null, null);

    expect($details['work_order']['quotation_for'])->toBe('Innovative Engineering')
        ->and($details['rows'])->toHaveCount(4)
        ->and(collect($details['rows'])->pluck('quotation_for')->unique()->all())->toBe(['Innovative Engineering']);

    $quotation->update(['signature_by' => null, 'concern_company_id' => null]);
    $workOrder->update(['concern_company_id' => null]);
    $this->seed(WorkOrderReportDemoSeeder::class);

    expect($quotation->refresh()->signature_by)->not->toBeEmpty()
        ->and($quotation->concern_company_id)->not->toBeNull()
        ->and($workOrder->refresh()->concern_company_id)->toBe($quotation->concern_company_id);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('runs after the accounting demo seeder without posting to the group parent', function () {
    adminUser();

    $this->seed(AccountingDemoSeeder::class);
    $this->seed(WorkOrderReportDemoSeeder::class);

    $bank = ChartOfAccount::query()->where('account_number', '1130')->firstOrFail();
    $demoBank = ChartOfAccount::query()->where('name', 'Demo Bank')->firstOrFail();

    expect($bank->is_transaction)->toBeFalse()
        ->and($bank->journalLines()->count())->toBe(0)
        ->and((float) $bank->balance)->toBe(0.0)
        ->and($demoBank->is_transaction)->toBeTrue()
        ->and(ledgerBalance($demoBank->account_number))->not->toBe(0.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});
