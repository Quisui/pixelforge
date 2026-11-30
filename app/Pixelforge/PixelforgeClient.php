<?php

namespace App\Pixelforge;

use App\Enums\PixelforgeErrorCode;
use App\Models\Generation;
use App\Money\Nanodollars;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

final class PixelforgeClient
{
    private const DEFAULT_RETRY_AFTER = 5;

    private const TIMEOUT = 10;

    /** @return array<string, int> */
    public function usage(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $first = $start->toDateString();
        $last = $end->toDateString();
        try {
            $response = $this->request()
                ->get('/usage', [
                    'start_date' => $first, 'end_date' => $last,
                ]);
        } catch (ConnectionException) {
            throw new OutcomeUnknown('Usage lookup outcome is unknown.');
        }

        if ($response->status() === 200) {
            $rows = $response->json('data');
            if (! is_array($rows) || ! array_is_list($rows)) {
                throw new OutcomeUnknown('Invalid usage response.');
            }
            $usage = [];
            foreach ($rows as $row) {
                $date = is_array($row) ? ($row['date'] ?? null) : null;
                $cost = is_array($row) ? ($row['cost_usd'] ?? null) : null;
                if (! is_string($date) || ! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
                    || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                    || $date < $first || $date > $last || isset($usage[$date])
                    || ! is_string($cost)) {
                    throw new OutcomeUnknown('Invalid usage response.');
                }
                try {
                    $usage[$date] = Nanodollars::parseUsd($cost);
                    if (strlen(explode('.', $cost)[1] ?? '') !== 9) {
                        throw new OutcomeUnknown('Invalid usage response.');
                    }
                } catch (InvalidArgumentException) {
                    throw new OutcomeUnknown('Invalid usage response.');
                }
            }

            return $usage;
        }

        throw $this->exception($response, 'Usage lookup outcome is unknown.');
    }

    public function find(string $pixelforgeId): GenerationSnapshot
    {
        try {
            $response = $this->request()
                ->get('/generations/'.rawurlencode($pixelforgeId));
        } catch (ConnectionException) {
            throw new OutcomeUnknown('Generation lookup outcome is unknown.');
        }
        if ($response->status() === 200) {
            $payload = $response->json();
            if (is_array($payload)) {
                try {
                    $snapshot = GenerationSnapshot::fromApi($payload);
                    if ($snapshot->id === $pixelforgeId) {
                        return $snapshot;
                    }
                } catch (InvalidSnapshot) {
                    // Malformed lookup bodies cannot confirm the current state.
                }
            }
            throw new OutcomeUnknown('Invalid generation lookup response.');
        }
        throw $this->exception($response, 'Generation lookup outcome is unknown.');
    }

    public function create(Generation $generation): GenerationSnapshot
    {
        try {
            $response = $this->request()->withHeaders(['Idempotency-Key' => $generation->id])
                ->post('/generations', [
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

        throw $this->exception($response, 'Submission outcome is unknown.');
    }

    /** @return array<string, mixed> */
    public function pricing(): array
    {
        try {
            $response = $this->request(authenticated: false)->get('/pricing');
        } catch (ConnectionException) {
            throw new OutcomeUnknown('Pricing lookup outcome is unknown.');
        }
        if ($response->failed()) {
            throw $this->exception($response, 'Pricing lookup outcome is unknown.');
        }
        $payload = $response->json();
        if (! is_array($payload)) {
            throw new OutcomeUnknown('Pricing response must be a JSON object.');
        }

        return $payload;
    }

    private function request(bool $authenticated = true): PendingRequest
    {
        $request = Http::acceptJson()->timeout(self::TIMEOUT)
            ->baseUrl(rtrim(config()->string('services.pixelforge.base_url'), '/'));

        return $authenticated ? $request->withToken(config()->string('services.pixelforge.api_key')) : $request;
    }

    private function exception(Response $response, string $unknownMessage): PixelforgeRejected|OutcomeUnknown
    {
        $code = $response->json('error.code');
        $mapped = PixelforgeErrorCode::fromResponse(is_string($code) ? $code : null);
        if ($response->clientError() || ($response->status() === 503 && $mapped === PixelforgeErrorCode::Overloaded)) {
            $header = $response->header('Retry-After');

            return new PixelforgeRejected($mapped, ctype_digit($header) ? intval($header) : self::DEFAULT_RETRY_AFTER);
        }

        return new OutcomeUnknown($unknownMessage);
    }
}
