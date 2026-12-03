<?php

use App\Http\Controllers\Api\V1\Academic\BatchController;
use App\Http\Controllers\Api\V1\Academic\BatchStudentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Batches (docs/ARCHITECTURE.md §11) — batches, status transitions and
| assignment of enrollments to batches. Authorization: BatchPolicy.
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('batches/options', [BatchController::class, 'options'])->name('batches.options');

    Route::post('batches/{batch}/status', [BatchController::class, 'changeStatus'])
        ->whereNumber('batch')
        ->name('batches.status');

    Route::get('batches/{batch}/students', [BatchStudentController::class, 'index'])
        ->whereNumber('batch')
        ->name('batches.students.index');
    Route::post('batches/{batch}/students', [BatchStudentController::class, 'store'])
        ->whereNumber('batch')
        ->name('batches.students.store');
    Route::delete('batches/{batch}/students/{enrollment}', [BatchStudentController::class, 'destroy'])
        ->whereNumber(['batch', 'enrollment'])
        ->name('batches.students.destroy');

    Route::apiResource('batches', BatchController::class)->whereNumber('batch');
});
