<?php

use App\Http\Controllers\EstimateController;
use App\Http\Controllers\GenerationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::post('estimate', EstimateController::class)
    ->middleware(['auth', 'throttle:estimate'])
    ->name('estimate');

Route::get('generations/{generation}/retry', [GenerationController::class, 'retry'])
    ->middleware('auth')
    ->name('generations.retry');

Route::post('generations', [GenerationController::class, 'store'])
    ->middleware(['auth', 'throttle:generate'])
    ->name('generations.store');

Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
