<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();
        $response = $next($request);
        $response->headers->set('Content-Security-Policy', $this->policy());
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function policy(): string
    {
        $disk = config('filesystems.generation_images_disk');
        $provider = $this->origin(config()->string('services.pixelforge.base_url'));
        $bucket = $this->bucketOrigin($disk);
        $dev = Vite::isRunningHot() ? $this->origin(trim(File::get(Vite::hotFile()))) : '';
        $socket = str_replace(['https://', 'http://'], ['wss://', 'ws://'], $dev);

        return "default-src 'self'; script-src 'self' 'nonce-".Vite::cspNonce()."' {$dev}; "
            ."style-src 'self' 'unsafe-inline' {$dev}; img-src 'self' data: {$provider} {$bucket}; "
            ."font-src 'self' data: {$dev}; connect-src 'self' {$dev} {$socket}; "
            ."object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";
    }

    // A private S3 bucket has no public URL; images use presigned URLs, so allow their host.
    private function bucketOrigin(string $disk): string
    {
        $url = config("filesystems.disks.{$disk}.url") ?? '';
        if ($url !== '' || config("filesystems.disks.{$disk}.driver") !== 's3') {
            return $this->origin($url);
        }

        try {
            return $this->origin(Storage::disk($disk)->temporaryUrl('csp-probe', now()->addMinute()));
        } catch (\Throwable) {
            Log::warning('Could not determine generation image bucket origin.', ['disk' => $disk]);

            return '';
        }
    }

    private function origin(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! in_array($parts['scheme'], ['http', 'https'], true)) {
            return '';
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
