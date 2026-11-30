<?php

use App\Models\Generation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;

it('prevents lazy loading outside production', function () {
    Generation::factory()->count(2)->create();
    expect(Model::preventsLazyLoading())->toBeTrue();
    expect(fn () => Generation::all()->first()->user)->toThrow(LazyLoadingViolationException::class);
});
