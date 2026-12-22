<?php

use Illuminate\Support\Facades\Route;

// The dashboard is a Vue single-page app: every non-API path serves the same shell
// and Vue Router picks the page. The JSON API lives under /api (routes/api.php).
Route::view('/{any?}', 'app')->where('any', '^(?!api|up).*$');
