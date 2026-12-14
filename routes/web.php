<?php

use App\Http\Controllers\Admin\UsageReportController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\GenerationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware('auth')->group(function () {
    Route::resource('generations', GenerationController::class)->only(['index', 'create', 'store']);

    Route::post('credits', [CreditController::class, 'store'])->name('credits.store');

    Route::get('admin/report', UsageReportController::class)
        ->middleware('can:viewAdminReport')
        ->name('admin.report');
});

require __DIR__.'/settings.php';
