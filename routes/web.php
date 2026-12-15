<?php

use App\Http\Controllers\Admin\UsageReportController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\GenerationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware('auth')->group(function () {
    // Public demo with open registration: keep one user from burning the key's daily quota.
    Route::resource('generations', GenerationController::class)
        ->only(['index', 'create', 'store'])
        ->middlewareFor('store', 'throttle:10,1');

    Route::post('credits', [CreditController::class, 'store'])
        ->middleware('throttle:5,60')
        ->name('credits.store');

    Route::get('admin/report', UsageReportController::class)
        ->middleware('can:viewAdminReport')
        ->name('admin.report');
});

require __DIR__.'/settings.php';
