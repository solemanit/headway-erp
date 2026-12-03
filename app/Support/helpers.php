<?php

use App\Services\Settings\SettingsService;

if (! function_exists('setting')) {
    /**
     * Typed value of a system setting (config/erp.php "settings"), falling back
     * to its configured default and then to $default.
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingsService::class)->get($key, $default);
    }
}
