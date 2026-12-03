<?php

use App\Http\Controllers\Api\V1\Attendance\EmployeeAttendanceController;
use App\Http\Controllers\Api\V1\Attendance\StudentAttendanceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Attendance (docs/ARCHITECTURE.md §11) — daily sheets, bulk recording,
| monthly registers and their exports for students (per batch) and staff.
| Authorization: StudentAttendancePolicy, EmployeeAttendancePolicy.
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'active'])->prefix('attendance')->name('attendance.')->group(function (): void {
    Route::get('students', [StudentAttendanceController::class, 'index'])->name('students.index');
    Route::post('students', [StudentAttendanceController::class, 'store'])->name('students.store');
    Route::get('students/monthly', [StudentAttendanceController::class, 'monthly'])->name('students.monthly');
    Route::get('students/monthly/export', [StudentAttendanceController::class, 'export'])->name('students.monthly.export');

    Route::get('employees', [EmployeeAttendanceController::class, 'index'])->name('employees.index');
    Route::post('employees', [EmployeeAttendanceController::class, 'store'])->name('employees.store');
    Route::get('employees/monthly', [EmployeeAttendanceController::class, 'monthly'])->name('employees.monthly');
    Route::get('employees/monthly/export', [EmployeeAttendanceController::class, 'export'])->name('employees.monthly.export');
});
