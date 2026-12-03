<?php

use Illuminate\Support\Facades\Route;

// SPA entry point: every non-API GET request renders the Vue application shell.
Route::view('/{any?}', 'app')->where('any', '^(?!api|sanctum|storage|up).*$')->name('spa');
