<?php

namespace App\Providers;

use App\Services\Documents\PdfService;
use App\Services\Files\FileStorageService;
use App\Services\Numbering\DocumentNumberService;
use App\Services\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\View as ViewFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the shared ERP system services (settings, numbering, files, PDFs)
 * and shares the institute letterhead data with every pdf.* view.
 */
class ErpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FileStorageService::class);

        // Scoped singletons: one instance per request / queued job, so long-running
        // queue workers never keep a stale in-memory copy of the settings.
        $this->app->scoped(SettingsService::class);
        $this->app->scoped(DocumentNumberService::class);
        $this->app->scoped(PdfService::class);
    }

    public function boot(): void
    {
        ViewFactory::composer('pdf.*', function (View $view): void {
            $missing = array_diff(PdfService::SHARED_VIEW_KEYS, array_keys($view->getData()));
            if ($missing === []) {
                return;
            }

            $shared = $this->app->make(PdfService::class)->sharedViewData();
            foreach ($missing as $key) {
                $view->with($key, $shared[$key]);
            }
        });
    }
}
