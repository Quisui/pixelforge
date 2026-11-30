<?php

namespace App\Pixelforge;

use App\Enums\PixelforgeErrorCode;
use App\Models\Generation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class PixelforgeClient
{
    private const DEFAULT_RETRY_AFTER = 5;

    private const TIMEOUT = 10;

    public function create(Generation $generation): GenerationSnapshot
    {
        try {
            $response = Http::acceptJson()
                ->withToken(config()->string('services.pixelforge.api_key'))
                ->withHeaders(['Idempotency-Key' => $generation->id])
                ->timeout(self::TIMEOUT)
                ->post(rtrim(config()->string('services.pixelforge.base_url'), '/').'/generations', [
                    'prompt' => $generation->prompt, 'size' => $generation->size->value, 'quality' => $generation->quality->value,
                    'reference_images' => $generation->reference_images, 'metadata' => ['local_id' => $generation->id],
                ]);
        } catch (ConnectionException) {
            throw new OutcomeUnknown('Submission outcome is unknown.');
        }

        if ($response->status() === 202) {
            $payload = $response->json();
            if (! is_array($payload)) {
                throw new OutcomeUnknown('Invalid submission response.');
            }

            return GenerationSnapshot::fromApi($payload);
        }

        $code = $response->json('error.code');
        $mapped = PixelforgeErrorCode::fromResponse(is_string($code) ? $code : null);
        if ($response->clientError() || ($response->status() === 503 && $mapped === PixelforgeErrorCode::Overloaded)) {
            $header = $response->header('Retry-After');
            $seconds = ctype_digit($header) ? intval($header) : self::DEFAULT_RETRY_AFTER;
            throw new PixelforgeRejected($mapped, $seconds);
        }

        throw new OutcomeUnknown('Submission outcome is unknown.');
    }
}
