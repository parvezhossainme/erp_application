<?php

use App\Http\Controllers\Api\AccountReportController;
use App\Http\Controllers\Api\AccountTypeController;
use App\Http\Controllers\Api\AutomatedAccountController;
use App\Http\Controllers\Api\CashWithdrawController;
use App\Http\Controllers\Api\ChartOfAccountController;
use App\Http\Controllers\Api\FundTransferController;
use App\Http\Controllers\Api\IncomeExpenseTransactionController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    // Internal fund transfers, at the same URLs as the payroll_software Account
    // module's admin/accounting/internal-fund-transfer* pages.
    Route::prefix('/accounting')->name('fund-transfers.')->group(function () {
        Route::get('/internal-fund-transfer/list', [FundTransferController::class, 'index'])
            ->name('index')
            ->middleware('permission:fund-transfers.view');
        Route::post('/internal-fund-transfer-store', [FundTransferController::class, 'store'])
            ->name('store')
            ->middleware('permission:fund-transfers.create');
        Route::get('/internal-fund-transfer/{fund_transfer}', [FundTransferController::class, 'show'])
            ->whereNumber('fund_transfer')
            ->name('show')
            ->middleware('permission:fund-transfers.view');
        Route::delete('/internal-fund-transfer/{fund_transfer}', [FundTransferController::class, 'destroy'])
            ->whereNumber('fund_transfer')
            ->name('destroy')
            ->middleware('permission:fund-transfers.delete');
    });

    // Cash an employee withdraws into a petty cash account; pending until approved.
    Route::prefix('/accounting/cash-withdraws')->name('cash-withdraws.')->group(function () {
        Route::get('/', [CashWithdrawController::class, 'index'])
            ->name('index')
            ->middleware('permission:cash-withdraws.view');
        Route::get('/report', [CashWithdrawController::class, 'report'])
            ->name('report')
            ->middleware('permission:cash-withdraws.report');
        Route::post('/', [CashWithdrawController::class, 'store'])
            ->name('store')
            ->middleware('permission:cash-withdraws.create');
        Route::get('/{cash_withdraw}', [CashWithdrawController::class, 'show'])
            ->whereNumber('cash_withdraw')
            ->name('show')
            ->middleware('permission:cash-withdraws.view');
        Route::delete('/{cash_withdraw}', [CashWithdrawController::class, 'destroy'])
            ->whereNumber('cash_withdraw')
            ->name('destroy')
            ->middleware('permission:cash-withdraws.delete');
    });

    Route::get('/account-types', [AccountTypeController::class, 'index'])
        ->name('account-types.index')
        ->middleware('permission:ledger-accounts.view');

    // Same permission as the index it replaces in the account dropdowns.
    Route::get('/ledger-accounts/options', [ChartOfAccountController::class, 'options'])
        ->name('ledger-accounts.options')
        ->middleware('permission:ledger-accounts.view|ledger-accounts.update');

    // Accounts used by automatic debit/credit postings. Read is auth-only so
    // forms can preselect their defaults; changing them needs ledger update.
    Route::get('/automated-accounts', [AutomatedAccountController::class, 'index'])
        ->name('automated-accounts.index');
    Route::put('/automated-accounts', [AutomatedAccountController::class, 'update'])
        ->name('automated-accounts.update')
        ->middleware('permission:ledger-accounts.update');

    Route::get('/ledger-accounts/children', [ChartOfAccountController::class, 'children'])
        ->name('ledger-accounts.children')
        ->middleware('permission:ledger-accounts.create|ledger-accounts.update');

    Route::get('/ledger-accounts/{ledger_account}/next-account-number', [ChartOfAccountController::class, 'nextAccountNumber'])
        ->name('ledger-accounts.next-account-number')
        ->middleware('permission:ledger-accounts.create|ledger-accounts.update');

    Route::apiResource('ledger-accounts', ChartOfAccountController::class)
        ->middlewareFor(['index', 'show'], 'permission:ledger-accounts.view')
        ->middlewareFor('store', 'permission:ledger-accounts.create')
        ->middlewareFor('update', 'permission:ledger-accounts.update')
        ->middlewareFor('destroy', 'permission:ledger-accounts.delete');

    // Ledger reports, computed from the journal as in the payroll_software
    // Account module's admin/accounting/reports/* pages.
    Route::prefix('/accounting/reports')->name('account-reports.')->middleware('permission:account-reports.view')->group(function () {
        Route::get('/dashboard', [AccountReportController::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard-details', [AccountReportController::class, 'dashboardDetails'])->name('dashboard-details');
        Route::get('/general-ledger', [AccountReportController::class, 'generalLedger'])->name('general-ledger');
        Route::get('/trial-balance', [AccountReportController::class, 'trialBalance'])->name('trial-balance');
        Route::get('/ledger-balances', [AccountReportController::class, 'ledgerBalances'])->name('ledger-balances');
        Route::get('/profit-loss', [AccountReportController::class, 'profitAndLoss'])->name('profit-loss');
        Route::get('/balance-sheet', [AccountReportController::class, 'balanceSheet'])->name('balance-sheet');
        Route::get('/balance-sheet-details', [AccountReportController::class, 'balanceSheetDetails'])->name('balance-sheet-details');
        Route::get('/cash-transactions', [AccountReportController::class, 'cashTransactions'])->name('cash-transactions');
        Route::get('/supplier-statement', [AccountReportController::class, 'supplierStatement'])->name('supplier-statement');
        Route::get('/supplier-balances', [AccountReportController::class, 'supplierBalances'])->name('supplier-balances');
        Route::get('/customer-statement', [AccountReportController::class, 'customerStatement'])->name('customer-statement');
        Route::get('/supplier-payments', [AccountReportController::class, 'supplierPayments'])->name('supplier-payments');
        Route::get('/customer-payments', [AccountReportController::class, 'customerPayments'])->name('customer-payments');
        Route::get('/expense-details', [AccountReportController::class, 'expenseDetails'])->name('expense-details');
        Route::get('/sales-purchase-summary', [AccountReportController::class, 'salesPurchaseSummary'])->name('sales-purchase-summary');
        Route::get('/sales', [AccountReportController::class, 'salesRegister'])->name('sales');
        Route::get('/purchases', [AccountReportController::class, 'purchaseRegister'])->name('purchases');
        Route::get('/purchase-items', [AccountReportController::class, 'purchaseItemDetails'])->name('purchase-items');
        Route::get('/sales-dashboard', [AccountReportController::class, 'salesDashboard'])->name('sales-dashboard');
        Route::get('/sales-dashboard-details', [AccountReportController::class, 'salesDashboardDetails'])->name('sales-dashboard-details');
        Route::get('/work-order-collections', [AccountReportController::class, 'workOrderCollections'])->name('work-order-collections');
        Route::get('/work-order-profitability', [AccountReportController::class, 'workOrderProfitability'])->name('work-order-profitability');
        Route::get('/work-order-details', [AccountReportController::class, 'workOrderDetails'])->name('work-order-details');
        Route::get('/customer-collections', [AccountReportController::class, 'customerCollections'])->name('customer-collections');
        Route::get('/bank-reconciliation', [AccountReportController::class, 'bankReconciliation'])->name('bank-reconciliation');
        Route::patch('/bank-reconciliation/cleared', [AccountReportController::class, 'markCleared'])
            ->name('bank-reconciliation.cleared')
            ->middleware('permission:account-reports.reconcile');
    });

    Route::apiResource('income-expenses', IncomeExpenseTransactionController::class)
        ->middlewareFor(['index', 'show'], 'permission:income-expenses.view')
        ->middlewareFor('store', 'permission:income-expenses.create')
        ->middlewareFor('update', 'permission:income-expenses.update')
        ->middlewareFor('destroy', 'permission:income-expenses.delete');
});
