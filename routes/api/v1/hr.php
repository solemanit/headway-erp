<?php

use App\Http\Controllers\Api\V1\HR\DepartmentController;
use App\Http\Controllers\Api\V1\HR\DesignationController;
use App\Http\Controllers\Api\V1\HR\EmployeeController;
use App\Http\Controllers\Api\V1\HR\EmployeeCourseController;
use App\Http\Controllers\Api\V1\HR\EmployeePhotoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| HR (docs/ARCHITECTURE.md §11) — departments, designations, employees.
|--------------------------------------------------------------------------
| Authorization: DepartmentPolicy, DesignationPolicy, EmployeePolicy.
*/

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('departments/options', [DepartmentController::class, 'options'])->name('departments.options');
    Route::apiResource('departments', DepartmentController::class)->whereNumber('department');

    Route::get('designations/options', [DesignationController::class, 'options'])->name('designations.options');
    Route::apiResource('designations', DesignationController::class)->whereNumber('designation');

    Route::get('employees/options', [EmployeeController::class, 'options'])->name('employees.options');
    Route::get('employees/export', [EmployeeController::class, 'export'])->name('employees.export');

    Route::post('employees/{employee}/photo', [EmployeePhotoController::class, 'store'])
        ->whereNumber('employee')
        ->middleware('throttle:uploads')
        ->name('employees.photo.store');
    Route::get('employees/{employee}/photo', [EmployeePhotoController::class, 'show'])
        ->whereNumber('employee')
        ->name('employees.photo.show');

    Route::get('employees/{employee}/courses', [EmployeeCourseController::class, 'index'])
        ->whereNumber('employee')
        ->name('employees.courses.index');
    Route::put('employees/{employee}/courses', [EmployeeCourseController::class, 'update'])
        ->whereNumber('employee')
        ->name('employees.courses.update');

    Route::apiResource('employees', EmployeeController::class)->whereNumber('employee');
});
