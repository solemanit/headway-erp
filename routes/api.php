<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
| Every module owns exactly one route file in routes/api/v1/{module}.php.
| Files are loaded in alphabetical order inside the /api/v1 prefix.
| Each module file applies its own middleware (normally ['auth:sanctum', 'active']).
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    $files = glob(__DIR__.'/api/v1/*.php') ?: [];
    sort($files);

    foreach ($files as $file) {
        require $file;
    }
});
