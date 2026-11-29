<?php

use Illuminate\Foundation\Bootstrap\LoadConfiguration;

it('loads Pixelforge settings through config from environment with safe defaults', function () {
    $settings = [
        'base_url' => ['PIXELFORGE_BASE_URL', 'https://example.invalid/v1', 'https://pixelforge.promptedit.dev/v1'],
        'api_key' => ['PIXELFORGE_API_KEY', 'test-key', null],
        'webhook_secret' => ['PIXELFORGE_WEBHOOK_SECRET', 'test-secret', null],
    ];
    $original = [];
    foreach ($settings as [$name]) {
        $original[$name] = [getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];
    }

    try {
        foreach ([false, true] as $configured) {
            $expected = [];
            foreach ($settings as $key => [$name, $value, $default]) {
                unset($_ENV[$name], $_SERVER[$name]);
                putenv($configured ? $name.'='.$value : $name);
                $expected[$key] = $configured ? $value : $default;
            }
            (new LoadConfiguration)->bootstrap($this->app);
            expect(config('services.pixelforge'))->toBe($expected);
        }
    } finally {
        foreach ($original as $name => [$value, $env, $server]) {
            $value === false ? putenv($name) : putenv($name.'='.$value);
            unset($_ENV[$name], $_SERVER[$name]);
            if ($env !== null) {
                $_ENV[$name] = $env;
            }
            if ($server !== null) {
                $_SERVER[$name] = $server;
            }
        }
    }
});
