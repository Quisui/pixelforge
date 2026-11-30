<?php

use App\Http\Controllers\CreditController;
use App\Http\Controllers\EstimateController;
use App\Http\Controllers\GenerateController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\HistoryController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect(auth()->check() ? '/generate' : '/login'))->name('home');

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
    Route::get('credits', [CreditController::class, 'index'])->name('credits.index');
    Route::post('credits/purchase', [CreditController::class, 'purchase'])->middleware('throttle:purchase')->name('credits.purchase');
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::get('generate', GenerateController::class)->name('generate');
    Route::get('history', HistoryController::class)->name('history');
});

require __DIR__.'/settings.php';
