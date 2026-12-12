<?php

use Illuminate\Support\Facades\Route;

// The web interface is a static SPA; application data is served by routes/api.php.
Route::get('/reset-password/{token}', fn () => response()->file(public_path('spa/index.html')))->name('password.reset');
Route::get('/{path?}', fn () => response()->file(public_path('spa/index.html')))->where('path', '^(?!api(?:/|$)).*');
