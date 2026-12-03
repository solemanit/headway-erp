<?php

use App\Http\Controllers\Api\V1\Students\StudentController;
use App\Http\Controllers\Api\V1\Students\StudentDocumentController;
use App\Http\Controllers\Api\V1\Students\StudentHistoryController;
use App\Http\Controllers\Api\V1\Students\StudentPhotoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Students (docs/ARCHITECTURE.md §11) — registration, profiles, status,
| photos, history, registration form PDF and export.
|--------------------------------------------------------------------------
| Authorization is enforced by App\Policies\StudentPolicy (students.*; the
| history lists additionally need enrollments/invoices/payments.view).
*/

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('students/options', [StudentController::class, 'options'])->name('students.options');
    Route::get('students/check-duplicate', [StudentController::class, 'checkDuplicate'])->name('students.check-duplicate');
    Route::get('students/export', [StudentDocumentController::class, 'export'])->name('students.export');

    Route::whereNumber('student')->group(function (): void {
        Route::post('students/{student}/status', [StudentController::class, 'changeStatus'])->name('students.status');

        Route::get('students/{student}/photo', [StudentPhotoController::class, 'show'])->name('students.photo.show');
        Route::post('students/{student}/photo', [StudentPhotoController::class, 'store'])
            ->middleware('throttle:uploads')
            ->name('students.photo.store');

        Route::get('students/{student}/enrollments', [StudentHistoryController::class, 'enrollments'])->name('students.enrollments');
        Route::get('students/{student}/invoices', [StudentHistoryController::class, 'invoices'])->name('students.invoices');
        Route::get('students/{student}/payments', [StudentHistoryController::class, 'payments'])->name('students.payments');

        Route::get('students/{student}/registration-pdf', [StudentDocumentController::class, 'registrationPdf'])
            ->name('students.registration-pdf');
    });

    Route::apiResource('students', StudentController::class)->whereNumber('student');
});
