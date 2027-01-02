<?php

use App\Http\Controllers\Api\PermissionCategoryController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserRoleController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('users', UserController::class)
        ->middlewareFor(['index', 'show'], 'permission:users.view')
        ->middlewareFor('store', 'permission:users.create')
        ->middlewareFor('update', 'permission:users.update')
        ->middlewareFor('destroy', 'permission:users.delete');

    Route::post('/users/{user}/roles', [UserRoleController::class, 'store'])
        ->name('users.roles.store')
        ->middleware('permission:users.update');
    Route::delete('/users/{user}/roles/{role}', [UserRoleController::class, 'destroy'])
        ->name('users.roles.destroy')
        ->middleware('permission:users.update');

    // Same permission as the index it replaces in the user form's role dropdown.
    Route::get('/roles/options', [RoleController::class, 'options'])
        ->name('roles.options')
        ->middleware('permission:roles.view');

    Route::apiResource('roles', RoleController::class)
        ->middlewareFor(['index', 'show'], 'permission:roles.view')
        ->middlewareFor('store', 'permission:roles.create')
        ->middlewareFor('update', 'permission:roles.update')
        ->middlewareFor('destroy', 'permission:roles.delete');

    Route::get('/permissions', [PermissionController::class, 'index'])
        ->name('permissions.index')
        ->middleware('permission:roles.view');

    // Permissions grouped by category: read by the role screens, managed on the permissions screen.
    Route::get('/permission-categories', [PermissionCategoryController::class, 'index'])
        ->name('permission-categories.index')
        ->middleware('permission:permissions.view|roles.view|roles.create|roles.update');
    Route::post('/permission-categories', [PermissionCategoryController::class, 'store'])
        ->name('permission-categories.store')
        ->middleware('permission:permissions.create');
    Route::put('/permission-categories/{permission_category}', [PermissionCategoryController::class, 'update'])
        ->name('permission-categories.update')
        ->middleware('permission:permissions.update');
    Route::post('/permission-categories/{permission_category}/permissions', [PermissionCategoryController::class, 'storePermission'])
        ->name('permission-categories.permissions.store')
        ->middleware('permission:permissions.create');
});
