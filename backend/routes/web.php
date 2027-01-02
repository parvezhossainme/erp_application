<?php

use App\Http\Controllers\SystemController;
use Illuminate\Support\Facades\Route;

Route::get('/clear-cache', [SystemController::class, 'clearCache']);
Route::get('/', [SystemController::class, 'welcome'])->name('welcome');
Route::get('/optimize-clear', [SystemController::class, 'optimizeClear']);
