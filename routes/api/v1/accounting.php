<?php

use App\Http\Controllers\Api\V1\Accounting\AccountController;
use App\Http\Controllers\Api\V1\Accounting\AccountingPeriodController;
use App\Http\Controllers\Api\V1\Accounting\FinancialStatementController;
use App\Http\Controllers\Api\V1\Accounting\JournalEntryController;
use App\Services\Accounting\AccountingExporter;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Accounting (docs/ARCHITECTURE.md §7.5–§7.8, §11) — chart of accounts,
| accounting periods, journal vouchers and financial statements.
|--------------------------------------------------------------------------
| Authorization: App\Policies\AccountPolicy (accounts.*),
| App\Policies\JournalEntryPolicy (journal_entries.*),
| App\Policies\AccountingPeriodPolicy (accounting_periods.*) and the
| financial_reports.view|print|export permissions for statements.
*/

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    // Chart of accounts
    Route::get('accounts/tree', [AccountController::class, 'tree'])->name('accounts.tree');
    Route::get('accounts/options', [AccountController::class, 'options'])->name('accounts.options');
    Route::apiResource('accounts', AccountController::class)->whereNumber('account');

    // Accounting periods
    Route::get('accounting-periods', [AccountingPeriodController::class, 'index'])->name('accounting-periods.index');
    Route::post('accounting-periods/generate', [AccountingPeriodController::class, 'generate'])->name('accounting-periods.generate');
    Route::whereNumber('period')->group(function (): void {
        Route::post('accounting-periods/{period}/close', [AccountingPeriodController::class, 'close'])->name('accounting-periods.close');
        Route::post('accounting-periods/{period}/reopen', [AccountingPeriodController::class, 'reopen'])->name('accounting-periods.reopen');
    });

    // Journal vouchers
    Route::whereNumber('entry')->group(function (): void {
        Route::post('journal-entries/{entry}/post', [JournalEntryController::class, 'post'])
            ->middleware('throttle:financial')
            ->name('journal-entries.post');
        Route::post('journal-entries/{entry}/reverse', [JournalEntryController::class, 'reverse'])
            ->middleware('throttle:financial')
            ->name('journal-entries.reverse');
        Route::get('journal-entries/{entry}/pdf', [JournalEntryController::class, 'pdf'])->name('journal-entries.pdf');
    });
    Route::apiResource('journal-entries', JournalEntryController::class)
        ->parameters(['journal-entries' => 'entry'])
        ->whereNumber('entry');

    // Financial statements
    Route::get('financial-statements/{statement}', [FinancialStatementController::class, 'show'])
        ->whereIn('statement', array_keys(AccountingExporter::STATEMENTS))
        ->name('financial-statements.show');
    Route::get('accounting/income-summary', [FinancialStatementController::class, 'incomeSummary'])->name('accounting.income-summary');
});
