<?php

use App\Models\ChartOfAccount;
use App\Models\WorkOrder;
use Database\Seeders\ChartOfAccountSeeder;

beforeEach(function () {
    $this->seed(ChartOfAccountSeeder::class);
    $this->actor = adminUser();
    $this->cash = ChartOfAccount::query()->where('account_number', '1110')->firstOrFail();
    $this->fromDate = today()->subMonth()->toDateString();
    $this->toDate = today()->toDateString();
});

it('loads every accounting report endpoint after the chart update', function () {
    $workOrder = WorkOrder::factory()->create();
    $dates = ['from_date' => $this->fromDate, 'to_date' => $this->toDate];

    $urls = [
        '/api/accounting/reports/general-ledger?'.http_build_query([
            'account_id' => $this->cash->id,
            ...$dates,
        ]),
        '/api/accounting/reports/bank-reconciliation?'.http_build_query([
            'account_id' => $this->cash->id,
            ...$dates,
        ]),
        '/api/accounting/reports/trial-balance?'.http_build_query([...$dates, 'report_type' => 'as_of_date']),
        '/api/accounting/reports/trial-balance?'.http_build_query([...$dates, 'report_type' => 'as_of_period']),
        '/api/accounting/reports/ledger-balances?'.http_build_query(['to_date' => $this->toDate]),
        '/api/accounting/reports/profit-loss?'.http_build_query($dates),
        '/api/accounting/reports/dashboard?'.http_build_query($dates),
        '/api/accounting/reports/balance-sheet?'.http_build_query(['to_date' => $this->toDate]),
        '/api/accounting/reports/balance-sheet-details?'.http_build_query(['to_date' => $this->toDate]),
        '/api/accounting/reports/cash-transactions?'.http_build_query([
            'account_ids' => [$this->cash->id],
            ...$dates,
        ]),
        '/api/accounting/reports/expense-details?'.http_build_query($dates),
        '/api/accounting/reports/sales-purchase-summary?'.http_build_query($dates),
        '/api/accounting/reports/supplier-statement?'.http_build_query($dates),
        '/api/accounting/reports/supplier-balances',
        '/api/accounting/reports/customer-statement?'.http_build_query($dates),
        '/api/accounting/reports/supplier-payments?'.http_build_query($dates),
        '/api/accounting/reports/customer-payments?'.http_build_query($dates),
        '/api/accounting/reports/sales?'.http_build_query($dates),
        '/api/accounting/reports/purchases?'.http_build_query($dates),
        '/api/accounting/reports/purchase-items?'.http_build_query($dates),
        '/api/accounting/reports/sales-dashboard?'.http_build_query($dates),
        '/api/accounting/reports/work-order-collections?'.http_build_query($dates),
        '/api/accounting/reports/work-order-profitability?'.http_build_query($dates),
        '/api/accounting/reports/work-order-details?'.http_build_query([
            'work_order_id' => $workOrder->id,
            ...$dates,
        ]),
        '/api/accounting/reports/customer-collections?'.http_build_query([
            'period' => 'monthly',
            ...$dates,
        ]),
    ];

    foreach (['sales', 'purchase', 'receivable', 'payable', 'accounts_balance', 'expense', 'collection', 'work_orders'] as $card) {
        $urls[] = '/api/accounting/reports/dashboard-details?'.http_build_query([
            'card' => $card,
            ...$dates,
        ]);
    }

    foreach (['expense', 'collection', 'work_orders'] as $card) {
        foreach (['today', 'this_month', 'this_year'] as $period) {
            $urls[] = '/api/accounting/reports/dashboard-details?'.http_build_query([
                'card' => $card,
                'period' => $period,
            ]);
        }
    }

    foreach (['work_orders', 'completed', 'bill_submitted_not_paid', 'collection_due', 'sales', 'received', 'outstanding', 'largest'] as $card) {
        $urls[] = '/api/accounting/reports/sales-dashboard-details?'.http_build_query([
            'card' => $card,
            ...$dates,
        ]);
    }

    $this->actingAs($this->actor, 'sanctum');

    foreach ($urls as $url) {
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data']);
    }
});

it('keeps trial balance and balance sheet balanced with a new-chart opening-balance account', function () {
    $fromDate = '2026-01-01';
    $toDate = '2026-01-31';

    $id = $this->actingAs($this->actor, 'sanctum')
        ->postJson('/api/ledger-accounts', [
            'name' => 'Smoke Opening Account',
            'account_number' => '9940',
            'account_type_id' => 1,
            'is_transaction' => true,
            'opening_balance' => 2500,
            'opening_date' => '2026-01-15',
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($this->actor, 'sanctum')
        ->postJson("/api/ledger-accounts/{$id}/approve")
        ->assertOk();

    $query = http_build_query([
        'from_date' => $fromDate,
        'to_date' => $toDate,
        'report_type' => 'as_of_date',
    ]);

    $this->actingAs($this->actor, 'sanctum')
        ->getJson('/api/accounting/reports/trial-balance?'.$query)
        ->assertOk()
        ->assertJsonPath('data.total_debit', 2500)
        ->assertJsonPath('data.total_credit', 2500);

    $this->actingAs($this->actor, 'sanctum')
        ->getJson('/api/accounting/reports/balance-sheet?to_date='.$toDate)
        ->assertOk()
        ->assertJsonPath('data.total_assets', 2500)
        ->assertJsonPath('data.is_balanced', true);

    assertTrialBalanceBalanced();
    assertLedgerAuditClean();
});
