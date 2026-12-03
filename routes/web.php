<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'name' => 'Storecraft Studio API',
        'version' => '1.0.0',
        'docs' => '/docs/API.md',
        'health' => url('/api/v1/health'),
    ]);
});
