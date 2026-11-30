<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** @return array<string, mixed> */
function webhookFixture(?string $localId = null, string $status = 'succeeded', ?string $eventId = null): array
{
    return [
        'id' => $eventId ?? 'evt_'.Str::uuid(), 'object' => 'event', 'type' => 'generation.'.$status,
        'created_at' => '2026-11-29T12:00:05Z',
        'data' => ['object' => array_replace(generationFixture($status), ['metadata' => ['local_id' => $localId]])],
    ];
}

/** @param array<string, mixed> $payload */
function signedWebhook(array $payload, ?int $timestamp = null, string $secret = 'whsec_test', int $attempt = 1): TestResponse
{
    return postRawWebhook(json_encode($payload, JSON_THROW_ON_ERROR), $timestamp, $secret, $attempt);
}

function postRawWebhook(string $raw, ?int $timestamp = null, string $secret = 'whsec_test', int $attempt = 1, ?string $header = null): TestResponse
{
    $timestamp ??= now()->timestamp;

    return test()->call('POST', '/webhooks/pixelforge', server: [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $header ?? 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$raw, $secret),
        'HTTP_PIXELFORGE_EVENT_ID' => 'informational', 'HTTP_PIXELFORGE_EVENT_TYPE' => 'informational',
        'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => (string) $attempt,
    ], content: $raw);
}

/** @param array<mixed> $value
 * @return array<mixed>
 */
function canonicalWebhookPayload(array $value): array
{
    if (! array_is_list($value)) {
        ksort($value);
    }
    foreach ($value as &$item) {
        if (is_array($item)) {
            $item = canonicalWebhookPayload($item);
        }
    }

    return $value;
}
