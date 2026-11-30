<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

it('removes starter endpoints and commands while retaining private generation images', function () {
    expect(Route::has('dashboard'))->toBeFalse()
        ->and(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse()
        ->and(Route::has('storage.generation_images'))->toBeTrue()
        ->and(Artisan::all())->not->toHaveKeys(['inspire', 'user:make-admin']);
});
