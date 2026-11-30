<?php

use App\Pixelforge\WebhookSignature;

function signatureHeader(string $body, int $timestamp, string $secret = 'whsec_test'): string
{
    return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
}

it('verifies known raw bytes and inclusive timestamp boundaries', function (int $offset, bool $valid) {
    $body = '{"id":"evt_test"}';
    expect((new WebhookSignature)->verify($body, signatureHeader($body, 1800000000 + $offset), 'whsec_test', 1800000000))->toBe($valid);
})->with([[0, true], [-300, true], [300, true], [-301, false], [301, false]]);

it('rejects body byte changes including trailing newlines and a different secret', function (string $body, string $secret) {
    expect((new WebhookSignature)->verify($body, signatureHeader('{}', 1800000000), $secret, 1800000000))->toBeFalse();
})->with([['{ }', 'whsec_test'], ["{}\n", 'whsec_test'], ['{}', 'another_secret']]);

it('rejects malformed signature headers', function (string $header) {
    expect((new WebhookSignature)->verify('{}', $header, 'whsec_test', 1800000000))->toBeFalse();
})->with(['', 'garbage', 't=1800000000', 'v1='.str_repeat('a', 64), 't=,v1=x', 't=no,v1=x', 't=1.8e9,v1=x', 't=-1,v1=x', 't=1800000000,v1=bad', 't=1800000000,v1='.str_repeat('g', 64), 't=1800000000,v1='.str_repeat('a', 63), 't=999999999999999999999999999999999999,v1=x']);

it('accepts any matching v1 for secret rotation', function () {
    $header = 't=1800000000,v1='.str_repeat('a', 64).',v1='.hash_hmac('sha256', '1800000000.{}', 'whsec_test');
    expect((new WebhookSignature)->verify('{}', $header, 'whsec_test', 1800000000))->toBeTrue();
});
