<?php

use App\Http\Controllers\Api\ChartOfAccountController;
use App\Http\Controllers\Api\Hr\DepartmentController;
use App\Http\Controllers\Api\Hr\DesignationController;
use App\Http\Controllers\Api\Hr\EmployeeAdvanceController;
use App\Http\Controllers\Api\Hr\EmployeeController;
use App\Http\Controllers\Api\Hr\EmployeeFileController;
use App\Http\Controllers\Api\Hr\EmployeeWorkController;
use App\Http\Controllers\Api\Hr\HrReportController;
use App\Http\Controllers\Api\Hr\PayrollController;
use App\Http\Controllers\Api\Hr\SalaryDetailController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    /* ====================== HR & Payroll ====================== */
    Route::prefix('/hr')->name('hr.')->group(function () {
        Route::get('/dashboard', [HrReportController::class, 'dashboard'])
            ->name('dashboard')
            ->middleware('permission:employees.view|payroll.view');

        Route::apiResource('departments', DepartmentController::class)
            ->except('destroy')
            ->middlewareFor(['index', 'show'], 'permission:departments.view')
            ->middlewareFor('store', 'permission:departments.create')
            ->middlewareFor('update', 'permission:departments.update');
        Route::patch('/departments/{department}/status', [DepartmentController::class, 'updateStatus'])
            ->name('departments.status')
            ->middleware('permission:departments.update');

        Route::apiResource('designations', DesignationController::class)
            ->except('destroy')
            ->middlewareFor(['index', 'show'], 'permission:designations.view')
            ->middlewareFor('store', 'permission:designations.create')
            ->middlewareFor('update', 'permission:designations.update');
        Route::patch('/designations/{designation}/status', [DesignationController::class, 'updateStatus'])
            ->name('designations.status')
            ->middleware('permission:designations.update');

        Route::get('/employees/options', [EmployeeController::class, 'options'])
            ->name('employees.options')
            ->middleware('permission:employees.view|employee-works.view|payroll.view|hr-reports.view');

        // Employee pickers on the work, advance, payroll, report, purchase and income/expense
        // screens; same permissions as the index they used to load.
        Route::get('/employees/lookup', [EmployeeController::class, 'lookup'])
            ->name('employees.lookup')
            ->middleware('permission:employees.view|employee-works.view|employee-advances.create|hr-reports.view|purchases.create|purchases.update|income-expenses.create|income-expenses.update');

        Route::get('/employees', [EmployeeController::class, 'index'])
            ->name('employees.index')
            ->middleware('permission:employees.view|employee-works.view|employee-advances.create|hr-reports.view|purchases.create|purchases.update|income-expenses.create|income-expenses.update');
        Route::apiResource('employees', EmployeeController::class)
            ->except('index')
            ->middlewareFor('show', 'permission:employees.view')
            ->middlewareFor('store', 'permission:employees.create')
            ->middlewareFor('update', 'permission:employees.update')
            ->middlewareFor('destroy', 'permission:employees.delete');

        Route::post('/employees/{employee}/files', [EmployeeFileController::class, 'store'])
            ->name('employees.files.store')
            ->middleware('permission:employees.update');
        Route::get('/employee-files/{employee_file}/download', [EmployeeFileController::class, 'download'])
            ->name('employee-files.download')
            ->middleware('permission:employees.view');
        Route::delete('/employee-files/{employee_file}', [EmployeeFileController::class, 'destroy'])
            ->name('employee-files.destroy')
            ->middleware('permission:employees.update');

        Route::get('/employees/{employee}/salary-details', [SalaryDetailController::class, 'index'])
            ->name('employees.salary-details.index')
            ->middleware('permission:salary-configs.view');
        Route::get('/employees/{employee}/salary-detail-logs', [SalaryDetailController::class, 'logs'])
            ->name('employees.salary-detail-logs.index')
            ->middleware('permission:salary-configs.view');
        Route::post('/employees/{employee}/salary-details', [SalaryDetailController::class, 'store'])
            ->name('employees.salary-details.store')
            ->middleware('permission:salary-configs.create');
        Route::put('/salary-details/{salary_detail}', [SalaryDetailController::class, 'update'])
            ->name('salary-details.update')
            ->middleware('permission:salary-configs.update');
        Route::delete('/salary-details/{salary_detail}', [SalaryDetailController::class, 'destroy'])
            ->name('salary-details.destroy')
            ->middleware('permission:salary-configs.delete');

        Route::get('/employee-works/find', [EmployeeWorkController::class, 'find'])
            ->name('employee-works.find')
            ->middleware('permission:employee-works.view');
        Route::get('/employee-works', [EmployeeWorkController::class, 'index'])
            ->name('employee-works.index')
            ->middleware('permission:employee-works.view|hr-reports.view');
        Route::apiResource('employee-works', EmployeeWorkController::class)
            ->only(['store', 'update', 'destroy'])
            ->middlewareFor('store', 'permission:employee-works.create')
            ->middlewareFor('update', 'permission:employee-works.update')
            ->middlewareFor('destroy', 'permission:employee-works.delete');

        // Cash/bank accounts that advances and salaries are paid from (or repaid into).
        Route::get('/payment-accounts', [ChartOfAccountController::class, 'paymentAccounts'])
            ->name('payment-accounts')
            ->middleware('permission:employee-advances.create|employee-advances.update|employee-advances.recover|payroll.pay');

        // Advance salary, recovered by installments at salary generation.
        Route::apiResource('employee-advances', EmployeeAdvanceController::class)
            ->middlewareFor(['index', 'show'], 'permission:employee-advances.view')
            ->middlewareFor('store', 'permission:employee-advances.create')
            ->middlewareFor('update', 'permission:employee-advances.update')
            ->middlewareFor('destroy', 'permission:employee-advances.delete');
        Route::post('/employee-advances/{employee_advance}/recoveries', [EmployeeAdvanceController::class, 'storeRecovery'])
            ->name('employee-advances.recoveries.store')
            ->middleware('permission:employee-advances.recover');
        Route::delete('/advance-recoveries/{advance_recovery}', [EmployeeAdvanceController::class, 'destroyRecovery'])
            ->name('advance-recoveries.destroy')
            ->middleware('permission:employee-advances.recover');

        Route::get('/payroll/preview', [PayrollController::class, 'preview'])
            ->name('payroll.preview')
            ->middleware('permission:payroll.generate');
        Route::post('/payroll/generate', [PayrollController::class, 'generate'])
            ->name('payroll.generate')
            ->middleware('permission:payroll.generate');
        Route::get('/salary-histories', [PayrollController::class, 'index'])
            ->name('salary-histories.index')
            ->middleware('permission:payroll.view|hr-reports.view');
        Route::post('/salary-histories/approve', [PayrollController::class, 'approve'])
            ->name('salary-histories.approve')
            ->middleware('permission:payroll.approve');
        Route::post('/salary-histories/pay', [PayrollController::class, 'pay'])
            ->name('salary-histories.pay')
            ->middleware('permission:payroll.pay');
        Route::post('/salary-histories/{salary_history}/payments', [PayrollController::class, 'storePayment'])
            ->whereNumber('salary_history')
            ->name('salary-histories.payments.store')
            ->middleware('permission:payroll.pay');
        Route::delete('/salary-payments/{salary_payment}', [PayrollController::class, 'destroyPayment'])
            ->name('salary-payments.destroy')
            ->middleware('permission:payroll.pay');
        Route::get('/salary-histories/{salary_history}', [PayrollController::class, 'show'])
            ->whereNumber('salary_history')
            ->name('salary-histories.show')
            ->middleware('permission:payroll.view');
        Route::post('/salary-histories/{salary_history}/cancel', [PayrollController::class, 'cancel'])
            ->whereNumber('salary_history')
            ->name('salary-histories.cancel')
            ->middleware('permission:payroll.cancel');

        Route::get('/reports/department-wise', [HrReportController::class, 'departmentWise'])
            ->name('reports.department-wise')
            ->middleware('permission:hr-reports.view');
        Route::get('/reports/salary-summary', [HrReportController::class, 'salarySummary'])
            ->name('reports.salary-summary')
            ->middleware('permission:hr-reports.view');
        Route::get('/reports/salary-changes', [HrReportController::class, 'salaryChanges'])
            ->name('reports.salary-changes')
            ->middleware('permission:hr-reports.view');
        Route::get('/reports/salary-due', [HrReportController::class, 'salaryDue'])
            ->name('reports.salary-due')
            ->middleware('permission:hr-reports.view|payroll.pay');
    });
});
