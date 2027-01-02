<?php

use App\Http\Controllers\Api\PermanentDeleteController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    // Only pending records can be removed for good; approved ones are soft deleted.
    Route::delete('/customers/{customer}/permanent', [PermanentDeleteController::class, 'customer'])
        ->name('customers.permanent-delete')
        ->middleware('permission:customers.delete');

    Route::delete('/work-orders/{work_order}/permanent', [PermanentDeleteController::class, 'workOrder'])
        ->name('work-orders.permanent-delete')
        ->middleware('permission:work-orders.delete');

    Route::delete('/suppliers/{supplier}/permanent', [PermanentDeleteController::class, 'supplier'])
        ->name('suppliers.permanent-delete')
        ->middleware('permission:suppliers.delete');

    Route::delete('/purchases/{purchase}/permanent', [PermanentDeleteController::class, 'purchase'])
        ->name('purchases.permanent-delete')
        ->middleware('permission:purchases.delete');

    Route::delete('/sales/{sale}/permanent', [PermanentDeleteController::class, 'sale'])
        ->name('sales.permanent-delete')
        ->middleware('permission:sales.delete');

    Route::delete('/accounting/internal-fund-transfer/{fund_transfer}/permanent', [PermanentDeleteController::class, 'fundTransfer'])
        ->name('fund-transfers.permanent-delete')
        ->middleware('permission:fund-transfers.delete');

    Route::delete('/accounting/cash-withdraws/{cash_withdraw}/permanent', [PermanentDeleteController::class, 'cashWithdraw'])
        ->name('cash-withdraws.permanent-delete')
        ->middleware('permission:cash-withdraws.delete');

    Route::delete('/accounting/purchase/payment/{supplier_payment}/permanent', [PermanentDeleteController::class, 'supplierPayment'])
        ->name('supplier-payments.permanent-delete')
        ->middleware('permission:supplier-payments.delete');

    Route::delete('/ledger-accounts/{ledger_account}/permanent', [PermanentDeleteController::class, 'ledgerAccount'])
        ->name('ledger-accounts.permanent-delete')
        ->middleware('permission:ledger-accounts.delete');

    Route::delete('/income-expenses/{income_expense}/permanent', [PermanentDeleteController::class, 'incomeExpense'])
        ->name('income-expenses.permanent-delete')
        ->middleware('permission:income-expenses.delete');
});
