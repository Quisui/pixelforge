<?php

use App\Events\GenerationFinalized;
use App\Listeners\StoreGenerationImage;
use App\Models\Generation;
use GuzzleHttp\Psr7\PumpStream;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('generation_images');
    $this->generation = Generation::factory()->succeeded()->create([
        'image_url' => 'https://images.test/result.png?secret=private', 'image_url_expires_at' => now()->addDay(),
    ]);
});

it('stores a PNG once and repairs a missing copy', function () {
    $png = "\x89PNG\r\n\x1a\nimage";
    Http::fake(['*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);
    $listener = new StoreGenerationImage;
    $listener->handle(new GenerationFinalized($this->generation));
    $path = 'generations/'.$this->generation->id.'.png';
    expect($this->generation->fresh()->image_path)->toBe($path);
    Storage::disk('generation_images')->assertExists($path);
    expect(Storage::disk('generation_images')->get($path))->toBe($png);
    $listener->handle(new GenerationFinalized($this->generation));
    Http::assertSentCount(1);
    Storage::disk('generation_images')->delete($path);
    $listener->handle(new GenerationFinalized($this->generation));
    Http::assertSentCount(2);
});

it('rejects permanent failures without leaking signed URLs', function (int $status, string $type, string $body) {
    Log::spy();
    Http::fake(['*' => Http::response($body, $status, ['Content-Type' => $type])]);
    (new StoreGenerationImage)->handle(new GenerationFinalized($this->generation));
    expect($this->generation->fresh()->image_path)->toBeNull();
    Storage::disk('generation_images')->assertDirectoryEmpty('generations');
    Log::shouldHaveReceived('warning')->with('Generation image copy rejected.', ['generation_id' => $this->generation->id, 'status' => $status]);
})->with([[404, 'image/png', ''], [410, 'image/png', ''], [200, 'text/html', 'html'], [200, 'image/png', 'bad'], [200, 'image/png', "\x89PNG\r\n\x1a\n".str_repeat('x', 10485760)]]);

it('retries server and connection failures with sanitized exceptions', function (bool $connection) {
    Http::fake(['*' => $connection ? Http::failedConnection() : Http::response('', 500)]);
    expect(fn () => (new StoreGenerationImage)->handle(new GenerationFinalized($this->generation)))
        ->toThrow(RuntimeException::class, 'Generation image copy temporarily unavailable.');
    expect($this->generation->fresh()->image_path)->toBeNull();
})->with([false, true]);

it('never fetches expired unsafe or failed images', function (array $changes) {
    Http::fake();
    $this->generation->forceFill($changes)->save();
    (new StoreGenerationImage)->handle(new GenerationFinalized($this->generation));
    Http::assertNothingSent();
})->with([
    [['image_url' => 'http://images.test/a.png']], [['image_url' => null]],
    [['image_url_expires_at' => now()->subDay()]], [['status' => 'failed', 'charged_cents' => 0, 'provider_cost_nano' => 0]],
]);

it('retries interrupted downloads without storing partial data or exposing signed URLs', function () {
    $stream = new PumpStream(function () {
        throw new RuntimeException('Read failed: https://images.test/result.png?secret=private');
    });
    Http::fake(['*' => Http::response($stream, 200, ['Content-Type' => 'image/png'])]);

    try {
        (new StoreGenerationImage)->handle(new GenerationFinalized($this->generation));
        test()->fail('Interrupted download must be retried.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Generation image copy temporarily unavailable.')
            ->and($exception->getPrevious())->toBeNull();
    }
    expect($this->generation->fresh()->image_path)->toBeNull();
    Storage::disk('generation_images')->assertDirectoryEmpty('generations');
});
