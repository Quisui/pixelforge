<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Browser');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** @return array<string, mixed> */
function pricingFixture(): array
{
    return json_decode(file_get_contents(__DIR__.'/Fixtures/pricing.json'), true, flags: JSON_THROW_ON_ERROR);
}

/** @return array<string, mixed> */
function generationFixture(string $status = 'queued'): array
{
    return [
        'id' => 'gen_example', 'status' => $status,
        'prompt' => str_repeat('a', 400), 'size' => '1536x1024', 'quality' => 'high',
        'reference_images' => ['https://example.test/one.png', 'https://example.test/two.png'],
        'metadata' => ['local_id' => '019aaa00-0000-7000-8000-000000000001'],
        'rates' => pricingFixture()['rates'],
        'usage' => $status === 'succeeded' ? [
            'input_text_tokens' => 115, 'input_image_tokens' => 1530, 'output_tokens' => 6450,
            'reasoning_tokens' => 8000, 'total_tokens' => 16095,
        ] : null,
        'error' => $status === 'failed' ? ['code' => 'content_policy_violation', 'message' => 'Rejected by provider.'] : null,
        'image_url' => $status === 'succeeded' ? 'https://example.test/signed.png' : null,
        'image_url_expires_at' => $status === 'succeeded' ? '2026-11-30T12:00:00Z' : null,
        'created_at' => '2026-11-29T12:00:00Z',
        'started_at' => $status !== 'queued' ? '2026-11-29T12:00:01Z' : null,
        'completed_at' => in_array($status, ['succeeded', 'failed'], true) ? '2026-11-29T12:00:05Z' : null,
    ];
}

/** @return array<string, mixed> */
function generationInput(): array
{
    return [
        'prompt' => str_repeat('a', 400), 'size' => '1536x1024', 'quality' => 'high',
        'reference_images' => ['https://example.test/one.png', 'https://example.test/two.png'],
    ];
}

require_once __DIR__.'/Support/PixelforgeWebhook.php';
