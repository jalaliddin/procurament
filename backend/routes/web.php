<?php

use Illuminate\Support\Facades\Route;

// Backend faqat API sifatida ishlaydi; SPA frontend konteyneridan beriladi.
Route::get('/', fn () => response()->json(['name' => config('app.name'), 'api' => url('/api/v1')]));
