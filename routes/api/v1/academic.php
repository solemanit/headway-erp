<?php

use App\Http\Controllers\Api\V1\Academic\CourseCategoryController;
use App\Http\Controllers\Api\V1\Academic\CourseController;
use App\Http\Controllers\Api\V1\Academic\CourseDocumentController;
use App\Http\Controllers\Api\V1\Academic\CourseModuleController;
use App\Http\Controllers\Api\V1\Academic\PromotionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Academic — courses (docs/ARCHITECTURE.md §11)
|--------------------------------------------------------------------------
| Course categories, courses (+ duplicate / status actions / statistics /
| export / options), course modules, course documents and promotions.
| Authorization: CourseCategoryPolicy, CoursePolicy (also modules),
| CourseDocumentPolicy (instructor data scoping) and PromotionPolicy.
| Batches live in routes/api/v1/batches.php.
*/

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    // Course categories
    Route::get('course-categories/options', [CourseCategoryController::class, 'options'])->name('course-categories.options');
    Route::apiResource('course-categories', CourseCategoryController::class)->whereNumber('course_category');

    // Courses
    Route::get('courses/options', [CourseController::class, 'options'])->name('courses.options');
    Route::get('courses/export', [CourseController::class, 'export'])->name('courses.export');
    Route::post('courses/{course}/duplicate', [CourseController::class, 'duplicate'])->whereNumber('course')->name('courses.duplicate');
    Route::post('courses/{course}/activate', [CourseController::class, 'activate'])->whereNumber('course')->name('courses.activate');
    Route::post('courses/{course}/deactivate', [CourseController::class, 'deactivate'])->whereNumber('course')->name('courses.deactivate');
    Route::post('courses/{course}/archive', [CourseController::class, 'archive'])->whereNumber('course')->name('courses.archive');
    Route::get('courses/{course}/statistics', [CourseController::class, 'statistics'])->whereNumber('course')->name('courses.statistics');
    Route::apiResource('courses', CourseController::class)
        ->whereNumber('course')
        ->middlewareFor(['store', 'update'], 'throttle:uploads');

    // Course modules (nested, {module} scoped to {course})
    Route::post('courses/{course}/modules/reorder', [CourseModuleController::class, 'reorder'])
        ->whereNumber('course')
        ->name('courses.modules.reorder');
    Route::apiResource('courses.modules', CourseModuleController::class)
        ->scoped()
        ->whereNumber(['course', 'module']);

    // Course documents (private files)
    Route::get('courses/{course}/documents', [CourseDocumentController::class, 'index'])
        ->whereNumber('course')
        ->name('courses.documents.index');
    Route::post('courses/{course}/documents', [CourseDocumentController::class, 'store'])
        ->whereNumber('course')
        ->middleware('throttle:uploads')
        ->name('courses.documents.store');
    Route::get('course-documents/{document}/download', [CourseDocumentController::class, 'download'])
        ->whereNumber('document')
        ->name('course-documents.download');
    Route::get('course-documents/{document}/preview', [CourseDocumentController::class, 'preview'])
        ->whereNumber('document')
        ->name('course-documents.preview');
    Route::post('course-documents/{document}/replace', [CourseDocumentController::class, 'replace'])
        ->whereNumber('document')
        ->middleware('throttle:uploads')
        ->name('course-documents.replace');
    Route::put('course-documents/{document}', [CourseDocumentController::class, 'update'])
        ->whereNumber('document')
        ->name('course-documents.update');
    Route::delete('course-documents/{document}', [CourseDocumentController::class, 'destroy'])
        ->whereNumber('document')
        ->name('course-documents.destroy');

    // Promotions
    Route::get('promotions/validate', [PromotionController::class, 'validateCode'])->name('promotions.validate');
    Route::apiResource('promotions', PromotionController::class)->whereNumber('promotion');
});
