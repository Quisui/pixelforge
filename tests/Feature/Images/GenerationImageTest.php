<?php

use App\Enums\ImageSource;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Storage::fake('generation_images')->buildTemporaryUrlsUsing(fn ($path, $expiry) => URL::temporarySignedRoute('storage.generation_images', $expiry, ['path' => $path], absolute: false));
    $this->travelTo(now()->setTime(12, 1));
});

it('chooses a stable private URL then provider then expired', function () {
    $g = Generation::factory()->succeeded()->create(['image_url' => 'https://images.test/file.png?secret=yes', 'image_url_expires_at' => now()->addDay()]);
    $owner = User::findOrFail($g->user_id);
    expect($g->image($owner)->source)->toBe(ImageSource::Provider);
    $g->image_path = 'generations/'.$g->id.'.png';
    $g->save();
    expect($g->image($owner)->source)->toBe(ImageSource::Stored);
    Storage::disk('generation_images')->put($g->image_path, 'png');
    $first = $g->image($owner);
    expect($first->source)->toBe(ImageSource::Stored)->and($first->url)->toContain('signature=');
    $this->travel(3)->minutes();
    expect($g->image($owner)->url)->toBe($first->url);
    $this->travel(16)->minutes();
    expect($g->image($owner)->url)->not->toBe($first->url);
    Storage::disk('generation_images')->delete($g->image_path);
    $g->image_path = null;
    $g->image_url_expires_at = now()->subSecond();
    expect($g->image($owner)->source)->toBe(ImageSource::Expired)->and($g->image($owner)->url)->toBeNull();
});

it('authorizes the image factory for owner or admin only', function () {
    $g = Generation::factory()->succeeded()->create();
    expect(fn () => $g->image(User::factory()->create()))->toThrow(AuthorizationException::class);
    expect(fn () => $g->image(null))->toThrow(AuthorizationException::class);
    expect(fn () => $g->image())->toThrow(ArgumentCountError::class);
    $admin = User::factory()->create(['is_admin' => true]);
    expect($g->image($admin)->source)->toBe(ImageSource::Expired);
});

it('has no image for non-successful rows', function (string $state) {
    $g = Generation::factory()->$state()->create();
    expect($g->image(User::findOrFail($g->user_id)))->toBeNull();
})->with(['pending', 'failed']);

it('shares only the four retry input fields', function () {
    $g = Generation::factory()->create();
    expect($g->retryInput())->toBe(['prompt' => $g->prompt, 'size' => $g->size->value, 'quality' => $g->quality->value, 'reference_images' => []]);
});
