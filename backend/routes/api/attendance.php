<?php

use App\Http\Controllers\Api\Attendance\AttendanceController;
use App\Http\Controllers\Api\Attendance\AttendanceHolidayController;
use App\Http\Controllers\Api\Attendance\AttendanceLogController;
use App\Http\Controllers\Api\Attendance\AttendancePeriodController;
use App\Http\Controllers\Api\Attendance\AttendanceSettingController;
use Illuminate\Support\Facades\Route;

// Device endpoint: add a dedicated ADMS authentication middleware before production.
// Route::post('/attendance/adms/cdata', [AdmsController::class, 'cdata']);

Route::middleware('auth:sanctum')->prefix('attendance')->group(function () {
    Route::get('/get-employees-for-attendance-in', [AttendanceController::class, 'getEmployeesForAttendanceIN'])
        ->name('attendance.employees-for-check-in')
        ->middleware('permission:attendance.check_in|attendance.view');
    Route::get('/get-employees-for-attendance-out', [AttendanceController::class, 'getEmployeesForAttendanceOUT'])
        ->name('attendance.employees-for-check-out')
        ->middleware('permission:attendance.check_out|attendance.view');
    Route::get('/working-hours', [AttendanceSettingController::class, 'workingHours'])->name('attendance.working-hours');

    Route::post('/check-in', [AttendanceController::class, 'checkIn'])
        ->name('attendance.check-in')
        ->middleware('permission:attendance.check_in');
    Route::post('/check-out/preview', [AttendanceController::class, 'previewCheckOut'])
        ->name('attendance.check-out.preview')
        ->middleware('permission:attendance.check_out');
    Route::post('/check-out', [AttendanceController::class, 'checkOut'])
        ->name('attendance.check-out')
        ->middleware('permission:attendance.check_out');

    // Holiday catalog managed from Settings > Attendance Settings. It lives under
    // /attendance because the data feeds attendance/overtime calculations.
    Route::middleware('permission:settings.update')->group(function () {
        Route::get('/settings', [AttendanceSettingController::class, 'show'])->name('attendance.settings.show');
        Route::put('/settings', [AttendanceSettingController::class, 'update'])->name('attendance.settings.update');
        Route::get('/holidays', [AttendanceHolidayController::class, 'index'])->name('attendance.holidays.index');
        Route::post('/holidays', [AttendanceHolidayController::class, 'store'])->name('attendance.holidays.store');
        Route::post('/holidays/sync/preview', [AttendanceHolidayController::class, 'syncPreview'])->name('attendance.holidays.sync-preview');
        Route::post('/holidays/sync', [AttendanceHolidayController::class, 'sync'])->name('attendance.holidays.sync');
        Route::put('/holidays/{attendance_holiday}', [AttendanceHolidayController::class, 'update'])->name('attendance.holidays.update');
        Route::delete('/holidays/{attendance_holiday}', [AttendanceHolidayController::class, 'destroy'])->name('attendance.holidays.destroy');
    });

    Route::post('/process-logs', [AttendanceController::class, 'processLogs'])
        ->name('attendance.process-logs')
        ->middleware('permission:attendance.process');
    Route::get('/logs', [AttendanceLogController::class, 'index'])
        ->name('attendance.logs.index')
        ->middleware('permission:attendance.view|attendance.process');
    // Route::get('/reports/monthly', [AttendanceReportController::class, 'monthly']);
    Route::get('/periods', [AttendancePeriodController::class, 'index'])
        ->name('attendance.periods.index')
        ->middleware('permission:attendance.view|attendance.process');
    Route::post('/periods/submit', [AttendancePeriodController::class, 'submit'])
        ->name('attendance.periods.submit')
        ->middleware('permission:attendance.process');
    Route::post('/periods/approve', [AttendancePeriodController::class, 'approve'])
        ->name('attendance.periods.approve')
        ->middleware('permission:attendance.process');
    Route::post('/periods/lock', [AttendancePeriodController::class, 'lock'])
        ->name('attendance.periods.lock')
        ->middleware('permission:attendance.process');
    Route::get('/', [AttendanceController::class, 'index'])
        ->name('attendance.index')
        ->middleware('permission:attendance.view');
    Route::put('/{dailyAttendance}', [AttendanceController::class, 'update'])
        ->whereNumber('dailyAttendance')
        ->name('attendance.update')
        ->middleware('permission:attendance.update');
    Route::delete('/{dailyAttendance}', [AttendanceController::class, 'destroy'])
        ->whereNumber('dailyAttendance')
        ->name('attendance.destroy')
        ->middleware('permission:attendance.delete');
    Route::get('/{dailyAttendance}', [AttendanceController::class, 'show'])
        ->whereNumber('dailyAttendance')
        ->name('attendance.show')
        ->middleware('permission:attendance.view');
    Route::post('/generate-monthly-records', [AttendanceController::class, 'generateMonthlyRecords'])
        ->name('attendance.generate-monthly-records')
        ->middleware('permission:attendance.process');
});
