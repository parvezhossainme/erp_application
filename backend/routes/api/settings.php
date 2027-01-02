<?php

use App\Http\Controllers\Api\CompanySettingController;
use App\Http\Controllers\Api\ConcernCompanyController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\QuotationTermController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    // Address dropdowns: any signed-in user may read the location lists.
    Route::prefix('/locations')->name('locations.')->group(function () {
        Route::get('/divisions', [LocationController::class, 'divisions'])->name('divisions');
        Route::get('/districts', [LocationController::class, 'districts'])->name('districts');
        Route::get('/upazilas', [LocationController::class, 'upazilas'])->name('upazilas');

        Route::middleware('permission:locations.create')->group(function () {
            Route::post('/divisions', [LocationController::class, 'storeDivision'])->name('divisions.store');
            Route::post('/districts', [LocationController::class, 'storeDistrict'])->name('districts.store');
            Route::post('/upazilas', [LocationController::class, 'storeUpazila'])->name('upazilas.store');
        });
    });

    // Every signed-in user needs the company branding (sidebar logo); only editing is gated.
    Route::get('/settings', [CompanySettingController::class, 'show'])->name('settings.show');
    Route::post('/settings', [CompanySettingController::class, 'update'])
        ->name('settings.update')
        ->middleware('permission:settings.update');

    // Sub-companies ("Quotation For" options). Reading is open to signed-in
    // users because the quotation form needs the list; managing needs settings.update.
    Route::get('/concern-companies', [ConcernCompanyController::class, 'index'])->name('concern-companies.index');
    Route::middleware('permission:settings.update')->group(function () {
        Route::post('/concern-companies', [ConcernCompanyController::class, 'store'])->name('concern-companies.store');
        Route::put('/concern-companies/{concern_company}', [ConcernCompanyController::class, 'update'])->name('concern-companies.update');
        Route::delete('/concern-companies/{concern_company}', [ConcernCompanyController::class, 'destroy'])->name('concern-companies.destroy');
    });

    // Terms & conditions catalog ("Terms and Conditions" options on quotations).
    // Reading is open to signed-in users because the quotation form needs the
    // active list; managing the catalog needs settings.update.
    Route::get('/quotation-terms', [QuotationTermController::class, 'index'])->name('quotation-terms.index');
    Route::middleware('permission:settings.update')->group(function () {
        Route::post('/quotation-terms', [QuotationTermController::class, 'store'])->name('quotation-terms.store');
        Route::post('/quotation-terms/reorder', [QuotationTermController::class, 'reorder'])->name('quotation-terms.reorder');
        Route::put('/quotation-terms/{quotation_term}', [QuotationTermController::class, 'update'])->name('quotation-terms.update');
        Route::patch('/quotation-terms/{quotation_term}/status', [QuotationTermController::class, 'updateStatus'])->name('quotation-terms.status');
        Route::delete('/quotation-terms/{quotation_term}', [QuotationTermController::class, 'destroy'])->name('quotation-terms.destroy');
    });
});
