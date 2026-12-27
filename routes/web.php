<?php

use App\Http\Controllers\Public\LandingController;
use Illuminate\Support\Facades\Route;

Route::get('/mobile-app', [LandingController::class, 'mobileApp'])->name('public.mobile_app');

require __DIR__ . '/auth.php';
require __DIR__ . '/uploads.php';
require __DIR__ . '/researcher.php';
require __DIR__ . '/reviewer.php';
require __DIR__ . '/secretariat.php';
require __DIR__ . '/chair.php';
require __DIR__ . '/super_admin.php';
