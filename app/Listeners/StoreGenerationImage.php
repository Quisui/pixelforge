<?php

namespace App\Listeners;

use App\Enums\GenerationStatus;
use App\Events\GenerationFinalized;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class StoreGenerationImage implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 5;

    public int $timeout = 40;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 90, 300];
    }

    public function shouldQueue(GenerationFinalized $event): bool
    {
        return $event->generation->status === GenerationStatus::Succeeded && $event->generation->image_url !== null;
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(GenerationFinalized $event): array
    {
        return [(new WithoutOverlapping('image-'.$event->generation->id))->releaseAfter(5)->expireAfter(60)];
    }

    public function handle(GenerationFinalized $event): void
    {
        $generation = $event->generation->refresh();
        $disk = Storage::disk(config('filesystems.generation_images_disk'));
        if (! $this->shouldQueue($event) || ! $generation->image_url_expires_at?->isFuture()
            || parse_url($generation->image_url, PHP_URL_SCHEME) !== 'https'
            || ($generation->image_path !== null && $disk->exists($generation->image_path))) {
            return;
        }
        try {
            // Owner permits any HTTPS host; redirects stay disabled to preserve that boundary.
            $response = Http::timeout(30)->withOptions(['stream' => true, 'allow_redirects' => false])->get($generation->image_url);
            if ($response->serverError() || $response->status() === 429) {
                throw new RuntimeException('Generation image copy temporarily unavailable.');
            }
            // shortcut: validate PNG signature without decoding; add a decoder if providers become untrusted.
            $stream = $response->toPsrResponse()->getBody();
            $body = '';
            while (! $stream->eof() && strlen($body) <= 10_485_760) {
                $chunk = $stream->read(min(8192, 10_485_761 - strlen($body)));
                if ($chunk === '') {
                    break;
                }
                $body .= $chunk;
            }
        } catch (ConnectionException|RuntimeException) {
            throw new RuntimeException('Generation image copy temporarily unavailable.');
        }
        if ($response->status() !== 200 || strtolower(trim(explode(';', $response->header('Content-Type'))[0])) !== 'image/png'
            || ! str_starts_with($body, "\x89PNG\r\n\x1a\n") || strlen($body) > 10_485_760) {
            Log::warning('Generation image copy rejected.', ['generation_id' => $generation->id, 'status' => $response->status()]);

            return;
        }
        $path = 'generations/'.$generation->id.'.png';
        if (! $disk->put($path, $body)) {
            throw new RuntimeException('Generation image could not be stored.');
        }
        $generation->image_path = $path;
        $generation->save();
    }
}
