<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

it('trusts forwarded scheme and client IP only through configured proxies', function (string $proxies, bool $secure, string $ip) {
    config(['trustedproxy.proxies' => $proxies]);
    Route::get('/proxy-check', fn (Request $request) => ['secure' => $request->secure(), 'ip' => $request->ip()]);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'])
        ->getJson('/proxy-check')->assertOk()->assertExactJson(['secure' => $secure, 'ip' => $ip]);
})->with([['*', true, '203.0.113.9'], ['', false, '192.0.2.10']]);
