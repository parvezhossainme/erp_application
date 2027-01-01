<?php

use App\Models\Customer;
use App\Models\Quotation;
use App\Models\WorkOrder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\CustomerWorkOrderSeeder;

it('seeds customers with approved opening balances posted to the ledger', function () {
    adminUser();

    $this->seed(CustomerSeeder::class);
    $this->seed(CustomerSeeder::class);

    $abc = Customer::query()->where('email', 'info1@abccorp.com')->sole();
    $xyz = Customer::query()->where('email', 'contact3@xyze.com')->sole();

    expect(Customer::count())->toBe(2)
        ->and($abc->isApproved())->toBeTrue()
        ->and($xyz->isApproved())->toBeTrue()
        ->and((float) $xyz->current_balance)->toBe(1000.0)
        ->and(activeLedgerEntry($abc))->toBeNull();

    assertActiveEntryLines($xyz, ['1150' => [1000, 0], '3110' => [0, 1000]]);
    expect(ledgerBalance('1150'))->toBe(1000.0)
        ->and(ledgerBalance('3110'))->toBe(-1000.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});

it('seeds work order demo customers with opening balances posted to the ledger and can be run twice', function () {
    adminUser();

    $this->seed(CustomerWorkOrderSeeder::class);

    $workOrders = WorkOrder::query()->with('quotation.concernCompany')->get();

    expect(Customer::count())->toBe(5)
        ->and(WorkOrder::count())->toBe(10)
        ->and(Customer::query()->whereNull('approved_at')->count())->toBe(0)
        ->and($workOrders->every(fn (WorkOrder $wo) => $wo->quotation_id !== null
            && $wo->concern_company_id !== null
            && $wo->concern_company_id === $wo->quotation?->concern_company_id
            && filled($wo->quotation?->signature_by)
            && ! empty($wo->quotation?->concernCompany?->signature_by)))->toBeTrue()
        ->and($workOrders->every(fn (WorkOrder $wo) => in_array($wo->status, WorkOrder::STATUSES, true)))->toBeTrue();

    assertActiveEntryLines(
        Customer::query()->where('email', 'info@alnoor-trading.com')->sole(),
        ['1150' => [25000, 0], '3110' => [0, 25000]],
    );
    expect(ledgerBalance('1150'))->toBe(87000.0)
        ->and(ledgerBalance('3110'))->toBe(-87000.0);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();

    $this->seed(CustomerWorkOrderSeeder::class);

    expect(Customer::count())->toBe(5)
        ->and(WorkOrder::count())->toBe(10)
        ->and(Quotation::count())->toBe(10)
        ->and(ledgerBalance('1150'))->toBe(87000.0)
        ->and(ledgerBalance('3110'))->toBe(-87000.0);
});
