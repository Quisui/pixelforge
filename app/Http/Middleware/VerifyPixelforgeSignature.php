<?php

namespace App\Http\Middleware;

use App\Pixelforge\WebhookSignature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class VerifyPixelforgeSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('services.pixelforge.webhook_secret');
        if (! is_string($secret) || $secret === '') {
            Log::error('Pixelforge webhook secret is not configured.');
            abort(500);
        }
        if (! (new WebhookSignature)->verify($request->getContent(), $request->header('Pixelforge-Signature', ''), $secret, now()->getTimestamp())) {
            abort(400);
        }

        return $next($request);
    }
}
