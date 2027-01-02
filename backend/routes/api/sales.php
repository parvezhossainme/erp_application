<?php

use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerTransactionController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SalePaymentController;
use App\Http\Controllers\Api\WorkOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('quotations', [QuotationController::class, 'index'])
        ->name('quotations.index')
        ->middleware('permission:quotation.view');
    // Same permission as the index it replaces in the work order form's quotation dropdown.
    Route::get('quotations/options', [QuotationController::class, 'options'])->name('quotations.options')->middleware('permission:quotation.view');
    Route::get('quotations/{quotation}', [QuotationController::class, 'show'])
        ->name('quotations.show')
        ->middleware('permission:quotation.view');
    Route::post('quotations', [QuotationController::class, 'store'])
        ->name('quotations.store')
        ->middleware('permission:quotation.create');
    Route::put('quotations/{quotation}', [QuotationController::class, 'update'])
        ->name('quotations.update')
        ->middleware('permission:quotation.update');
    Route::delete('quotations/{quotation}', [QuotationController::class, 'destroy'])
        ->name('quotations.destroy')
        ->middleware('permission:quotation.delete');

    // Same permission as the index it replaces in the customer dropdowns.
    Route::get('/customers/options', [CustomerController::class, 'options'])
        ->name('customers.options')
        ->middleware('permission:customers.view');

    Route::apiResource('customers', CustomerController::class)
        ->middlewareFor(['index', 'show'], 'permission:customers.view')
        ->middlewareFor('store', 'permission:customers.create')
        ->middlewareFor('update', 'permission:customers.update')
        ->middlewareFor('destroy', 'permission:customers.delete');

    // The purchase and income/expense forms tag entries with any work order.
    Route::get('/work-orders/options', [WorkOrderController::class, 'options'])
        ->name('work-orders.options')
        ->middleware('permission:work-orders.view|purchases.create|purchases.update|income-expenses.create|income-expenses.update|account-reports.view|settings.update');

    Route::apiResource('work-orders', WorkOrderController::class)
        ->middlewareFor(['index', 'show'], 'permission:work-orders.view')
        ->middlewareFor('store', 'permission:work-orders.create')
        ->middlewareFor('update', 'permission:work-orders.update')
        ->middlewareFor('destroy', 'permission:work-orders.delete');

    Route::get('/work-orders-list', [WorkOrderController::class, 'getWorkOrderListForDropdownMenu'])
        ->name('work-orders.list')
        ->middleware('permission:work-orders.view|attendance.check_in');

    // The sale form needs a customer's work orders even without work-orders.view.
    Route::get('/customers/{customer}/work-orders', [WorkOrderController::class, 'forCustomer'])
        ->name('customers.work-orders.index')
        ->middleware('permission:work-orders.view|sales.create|sales.update');

    // Same permission as the index it replaces in the product dropdowns.
    Route::get('/products/options', [ProductController::class, 'options'])
        ->name('products.options')
        ->middleware('permission:products.view|account-reports.view');

    Route::apiResource('products', ProductController::class)
        ->middlewareFor(['index', 'show'], 'permission:products.view')
        ->middlewareFor('store', 'permission:products.create')
        ->middlewareFor('update', 'permission:products.update')
        ->middlewareFor('destroy', 'permission:products.delete');

    Route::get('/customers/{customer}/transactions', [CustomerTransactionController::class, 'index'])
        ->name('customers.transactions.index')
        ->middleware('permission:customer-transactions.view');
    Route::post('/customers/{customer}/transactions', [CustomerTransactionController::class, 'store'])
        ->name('customers.transactions.store')
        ->middleware('permission:customer-transactions.create');
    Route::delete('/customers/{customer}/transactions/{transaction}', [CustomerTransactionController::class, 'destroy'])
        ->name('customers.transactions.destroy')
        ->middleware('permission:customer-transactions.delete');

    Route::apiResource('sales', SaleController::class)
        ->middlewareFor(['index', 'show'], 'permission:sales.view')
        ->middlewareFor('store', 'permission:sales.create')
        ->middlewareFor('update', 'permission:sales.update')
        ->middlewareFor('destroy', 'permission:sales.delete');

    Route::post('/sales/{sale}/payments', [SalePaymentController::class, 'store'])
        ->name('sales.payments.store')
        ->middleware('permission:sale-payments.create');
});
