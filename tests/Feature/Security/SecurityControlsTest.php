<?php

use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Inertia\DevTools\Http\Authorize;

beforeEach(function () {
    $hot = tempnam(sys_get_temp_dir(), 'pixelforge-vite-');
    unlink($hot);
    Vite::useHotFile($hot);
    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
    Queue::fake();
    Cache::put('catch-up-generations', true, 60);
});

afterEach(function () {
    if (is_file(Vite::hotFile())) {
        unlink(Vite::hotFile());
    }
});

it('allows the admin gate only for admins and protects generation ownership', function () {
    Route::get('/test-admin', fn () => 'allowed')->middleware(['web', 'auth', 'can:admin']);
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create();
    $admin = User::factory()->create(['is_admin' => true]);
    $stranger = User::factory()->create();
    expect(Gate::forUser($user)->allows('admin'))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('admin'))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $generation))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $generation))->toBeTrue()
        ->and(Gate::forUser($stranger)->allows('view', $generation))->toBeFalse();
    $this->actingAs($user)->get('/test-admin')->assertForbidden();
    $this->actingAs($admin)->get('/test-admin')->assertOk();
    $this->actingAs($stranger)->patch('/settings/profile', ['name' => $stranger->name, 'email' => $stranger->email, 'is_admin' => true])->assertRedirect();
    expect($stranger->fresh()->is_admin)->toBeFalse();
    expect((new User)->isFillable('is_admin'))->toBeFalse();
});

it('guards every nonpublic route and throttles money mutations', function () {
    $public = ['/', 'login', 'logout', 'register', 'forgot-password', 'reset-password', 'reset-password/{token}', 'confirm-password', 'user/confirm-password', 'up', 'webhooks/pixelforge'];
    foreach (Route::getRoutes() as $route) {
        $middleware = $route->gatherMiddleware();
        expect($middleware)->not->toContain('verified');
        if (str_starts_with($route->uri(), '_inertia/devtools/')) {
            expect($middleware)->toContain(Authorize::class);

            continue;
        }
        if (in_array($route->uri(), ['generation-images/{path}'], true)) {
            continue; // Signed filesystem URLs have their own authorization.
        }
        if (! in_array($route->uri(), $public, true)) {
            expect(in_array('auth', $middleware, true) || in_array('auth:web', $middleware, true), $route->uri())->toBeTrue();
        }
        if (in_array($route->getName(), ['estimate', 'generations.store', 'credits.purchase'], true)) {
            expect(collect($middleware)->contains(fn ($name) => str_starts_with($name, 'throttle:')), $route->uri())->toBeTrue();
        }
        if (str_starts_with($route->uri(), 'credits')) {
            expect($route->uri())->not->toContain('{');
        }
    }
});

it('revokes other sessions and remember tokens only after a valid password change', function (bool $valid) {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($user)->withSession(['marker' => true]);
    $current = session()->getId();
    $this->withCookie(config('session.cookie'), $current);
    foreach ([[$current, $user->id], ['other-browser', $user->id], ['unrelated', $other->id]] as [$id, $owner]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner, 'payload' => '', 'last_activity' => time()]);
    }
    $before = $user->remember_token;
    $response = $this->put('/settings/password', ['current_password' => $valid ? 'password' : 'wrong', 'password' => 'new-password', 'password_confirmation' => 'new-password']);
    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('current_password');
    expect(DB::table('sessions')->where('id', $current)->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'unrelated')->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'other-browser')->exists())->toBe(! $valid)
        ->and($user->fresh()->remember_token)->toBe($valid ? null : $before);
})->with([true, false]);

it('adds enforcing security headers on redirects pages and errors', function (string $url) {
    $response = $this->get($url);
    $response->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
        ->assertHeaderMissing('Strict-Transport-Security');
    $csp = $response->headers->get('Content-Security-Policy');
    expect($csp)->toContain("frame-ancestors 'none'", "base-uri 'self'", "form-action 'self'", "object-src 'none'", "style-src 'self' 'unsafe-inline'", 'https://pixelforge.promptedit.dev')
        ->not->toContain('unsafe-eval', 'publickey-credentials');
    expect(explode(';', $csp)[1])->not->toContain('unsafe-inline');
})->with(['/', '/login', '/missing-page', '/generate']);

it('nonces all built script tags on every rendered page including validation and Inertia responses', function () {
    expect(is_file(Vite::hotFile()))->toBeFalse();
    $user = User::factory()->create();
    foreach (['/login', '/register', '/forgot-password', '/reset-password/token', '/user/confirm-password', '/generate', '/history', '/credits', '/settings/profile', '/settings/security', '/settings/appearance'] as $url) {
        if ($url === '/user/confirm-password') {
            $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
        }
        $response = $this->get($url)->assertOk();
        $nonce = Vite::cspNonce();
        $response->assertHeader('Content-Security-Policy');
        expect($response->headers->get('Content-Security-Policy'))->toContain("'nonce-{$nonce}'");
        preg_match_all('/<script\b[^>]*>/', $response->getContent(), $scripts);
        expect($scripts[0])->not->toBeEmpty();
        foreach ($scripts[0] as $script) {
            if (str_contains($script, 'application/json')) {
                continue;
            }
            expect($script, $url)->toContain('nonce="'.$nonce.'"');
        }
        expect($response->getContent())->toContain('<style>');
    }
    $this->postJson('/credits/purchase', [])->assertUnprocessable()->assertHeader('Content-Security-Policy');
    $this->get('/credits', ['X-Inertia' => 'true'])->assertHeader('Content-Security-Policy');
});

it('allows the configured image bucket origin and restricts HSTS to production HTTPS', function () {
    config(['filesystems.generation_images_disk' => 's3', 'filesystems.disks.s3.url' => 'https://bucket.example.test/images']);
    $this->app->detectEnvironment(fn () => 'production');
    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    expect($this->get('/login')->headers->get('Content-Security-Policy'))->toContain('https://bucket.example.test')->not->toContain('/images');
});

it('omits the bucket origin when the disk URL is null or empty', function (?string $url) {
    config([
        'filesystems.generation_images_disk' => 'generation_images',
        'filesystems.disks.generation_images.url' => $url,
        'services.pixelforge.base_url' => 'https://provider.example.test/v1',
    ]);

    $response = $this->get('/login')->assertOk()->assertHeader('Content-Security-Policy');
    $policy = $response->headers->get('Content-Security-Policy');
    $images = collect(explode(';', $policy))->first(fn ($directive) => str_starts_with(trim($directive), 'img-src'));

    expect(trim($images))->toBe("img-src 'self' data: https://provider.example.test");
})->with([null, '']);

it('allows the presigned S3 image origin when the disk URL is empty', function (bool $pathStyle, string $origin, ?string $url) {
    config([
        'filesystems.generation_images_disk' => 'csp_s3',
        'filesystems.disks.csp_s3' => [
            'driver' => 's3', 'key' => 'fake-key', 'secret' => 'fake-secret', 'region' => 'auto',
            'endpoint' => 'https://example-account.r2.cloudflarestorage.com', 'bucket' => 'test-bucket',
            'url' => $url, 'use_path_style_endpoint' => $pathStyle,
        ],
    ]);

    $policy = $this->get('/login')->assertOk()->headers->get('Content-Security-Policy');
    $images = collect(explode(';', $policy))->first(fn ($directive) => str_starts_with(trim($directive), 'img-src'));

    expect(preg_split('/\s+/', trim($images)))->toContain($origin);
})->with([
    [true, 'https://example-account.r2.cloudflarestorage.com'],
    [false, 'https://test-bucket.example-account.r2.cloudflarestorage.com'],
])->with([null, '']);

it('omits a misconfigured S3 bucket origin and logs one warning', function () {
    Log::spy();
    config([
        'filesystems.generation_images_disk' => 'csp_broken',
        'filesystems.disks.csp_broken' => ['driver' => 's3', 'url' => null, 'region' => null],
        'services.pixelforge.base_url' => 'https://provider.example.test/v1',
    ]);

    $policy = $this->get('/login')->assertOk()->headers->get('Content-Security-Policy');
    $images = collect(explode(';', $policy))->first(fn ($directive) => str_starts_with(trim($directive), 'img-src'));

    expect(trim($images))->toBe("img-src 'self' data: https://provider.example.test");
    Log::shouldHaveReceived('warning')->once()->with('Could not determine generation image bucket origin.', ['disk' => 'csp_broken']);
});

it('allows hot Vite and websocket origins only while the hot file exists', function () {
    $hot = Vite::hotFile();
    expect(is_file($hot))->toBeFalse();
    try {
        file_put_contents($hot, 'http://localhost:5173');
        $csp = $this->get('/login')->assertOk()->headers->get('Content-Security-Policy');
        expect($csp)->toContain('http://localhost:5173', 'ws://localhost:5173');
    } finally {
        @unlink($hot);
    }
    expect($this->get('/login')->headers->get('Content-Security-Policy'))->not->toContain('localhost:5173');
});

it('defaults production sessions to secure encrypted HTTP-only lax cookies', function () {
    $this->app->detectEnvironment(fn () => 'production');
    $before = [$_ENV, $_SERVER];
    $processBefore = [];
    foreach (['APP_ENV', 'APP_DEBUG', 'SESSION_SECURE_COOKIE', 'SESSION_ENCRYPT'] as $key) {
        $processBefore[$key] = getenv($key);
        putenv($key);
    }
    unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE'], $_ENV['SESSION_ENCRYPT'], $_SERVER['SESSION_ENCRYPT']);
    $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
    $_ENV['APP_DEBUG'] = $_SERVER['APP_DEBUG'] = 'false';
    try {
        $config = require config_path('session.php');
        expect($config['secure'])->toBeTrue()->and($config['encrypt'])->toBeTrue()
            ->and($config['http_only'])->toBeTrue()->and($config['same_site'])->toBe('lax');
        expect((require config_path('app.php'))['debug'])->toBeFalse();
        expect(file_get_contents(base_path('.env.example')))->toContain('SESSION_SECURE_COOKIE=true', 'SESSION_ENCRYPT=true');
    } finally {
        [$_ENV, $_SERVER] = $before;
        foreach ($processBefore as $key => $value) {
            $value === false ? putenv($key) : putenv($key.'='.$value);
        }
    }
});

it('derives the provider image origin from the configured API URL', function () {
    config(['services.pixelforge.base_url' => 'https://custom-provider.test:8443/v1']);
    $policy = $this->get('/login')->headers->get('Content-Security-Policy');
    $images = collect(explode(';', $policy))->first(fn ($directive) => str_starts_with(trim($directive), 'img-src'));
    expect($images)->toContain('https://custom-provider.test:8443')
        ->not->toContain('/v1', 'https://pixelforge.promptedit.dev');
});
