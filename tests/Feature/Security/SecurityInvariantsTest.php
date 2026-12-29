<?php

use App\Http\Middleware\SanitizeInput;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;

uses(Tests\Support\RouteTestHelpers::class);

describe('SecurityHeaders middleware', function () {
    it('sets standard security headers and strips X-Powered-By', function () {
        $middleware = new SecurityHeaders;
        $request = Request::create('/', 'GET');

        $response = $middleware->handle($request, fn () => response('OK', 200));

        expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('X-Frame-Options'))->toBe('DENY')
            ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
            ->and($response->headers->get('Permissions-Policy'))->toContain('camera=()')
            ->and($response->headers->get('Content-Security-Policy'))->toContain("object-src 'none'")
            ->and($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'")
            ->and($response->headers->has('X-Powered-By'))->toBeFalse();
    });

    it('enforces strict nonce-based CSP and HSTS in production over HTTPS', function () {
        $originalEnv = app()->environment();
        app()->detectEnvironment(fn () => 'production');

        try {
            $middleware = new SecurityHeaders;
            $request = Request::create('https://example.com/', 'GET');

            $response = $middleware->handle($request, fn () => response('OK', 200));
            $csp = (string) $response->headers->get('Content-Security-Policy');

            expect($csp)->toContain('nonce-')
                ->and($csp)->not->toContain("'unsafe-inline'")
                ->and($csp)->not->toContain("'unsafe-eval'")
                ->and($csp)->toContain('upgrade-insecure-requests')
                ->and($csp)->toContain('block-all-mixed-content')
                ->and($response->headers->get('Strict-Transport-Security'))->toContain('max-age=31536000');
        } finally {
            app()->detectEnvironment(fn () => $originalEnv);
        }
    });
});

describe('SanitizeInput middleware protections', function () {
    it('blocks classic SQLi and XSS payloads with HTTP 400 on standard endpoints', function () {
        $middleware = new SanitizeInput;

        $sqli = Request::create("/api/jobs?search=' OR '1'='1", 'GET');
        expect($middleware->handle($sqli, fn () => response('OK', 200))->getStatusCode())->toBe(400);

        $union = Request::create('/api/jobs?search=1 UNION SELECT password FROM users', 'GET');
        expect($middleware->handle($union, fn () => response('OK', 200))->getStatusCode())->toBe(400);

        $xss = Request::create('/newsletter/subscribe', 'POST', [
            'name' => '<script>alert(1)</script>',
        ]);
        expect($middleware->handle($xss, fn () => response('OK', 200))->getStatusCode())->toBe(400);
    });

    it('allows rich HTML markup in CMS section payloads for authenticated admins', function () {
        $middleware = new SanitizeInput;
        $request = Request::create('/backend/cms/sections/update/1', 'PUT', [
            'data' => [
                'html' => '<div class="card"><h2>Welcome</h2><p>DUS Coastal Program</p></div>',
            ],
        ]);
        $request->setUserResolver(fn () => $this->createAdminUser());

        $response = $middleware->handle($request, fn () => response('OK', 200));
        expect($response->getStatusCode())->toBe(200);
    });
});

describe('Authentication route rate limiting', function () {
    beforeEach(function () {
        RateLimiter::clear(md5('register'.'127.0.0.1'));
    });

    it('throttles repeated POST requests to /register, /forgot-password, and /reset-password', function () {
        $endpoints = [
            ['/register', ['name' => 'A', 'email' => 'bad', 'password' => 'x']],
            ['/forgot-password', ['email' => 'nobody@example.com']],
            ['/reset-password', ['token' => 'fake', 'email' => 'nobody@example.com', 'password' => 'x', 'password_confirmation' => 'x']],
        ];

        foreach ($endpoints as [$uri, $payload]) {
            // Reset throttle buckets between endpoints
            $this->app['cache']->flush();

            $statuses = [];
            for ($i = 0; $i < 4; $i++) {
                $statuses[] = $this->post($uri, $payload)->status();
            }

            expect($statuses[3])->toBe(429, "Expected 4th request to {$uri} to be throttled (429), got: ".json_encode($statuses));
        }
    });
});

describe('Backup security invariants', function () {
    it('keeps Apache and IIS deny rules in storage/app/backups', function () {
        $htaccess = storage_path('app/backups/.htaccess');
        $webConfig = storage_path('app/backups/web.config');

        expect(File::exists($htaccess))->toBeTrue()
            ->and(File::get($htaccess))->toContain('Require all denied')
            ->and(File::exists($webConfig))->toBeTrue()
            ->and(File::get($webConfig))->toContain('accessType="Deny"');
    });

    it('blocks path traversal attempts on download, delete, and restore endpoints', function () {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        foreach (['../.env', '../../composer', 'sub/file', 'sub\\file'] as $badId) {
            $download = $this->get('/backend/backup/download?backup_id='.urlencode($badId));
            expect($download->status())->toBe(500)
                ->and($download->json('message'))->toContain('Invalid backup ID');

            $delete = $this->deleteJson('/backend/backup/delete', ['backup_id' => $badId]);
            expect($delete->status())->toBe(500)
                ->and($delete->json('message'))->toContain('Invalid backup ID');

            $restore = $this->postJson('/backend/backup/restore', ['backup_id' => $badId, 'type' => 'files']);
            expect($restore->status())->toBe(500)
                ->and($restore->json('message'))->toContain('Invalid backup ID');
        }
    });

    it('never overwrites the live .env file when restoring a backup archive containing .env', function () {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $envPath = base_path('.env');
        $envExists = File::exists($envPath);
        $originalEnv = $envExists ? File::get($envPath) : null;

        $backupId = 'phpunit_env_guard_'.uniqid();
        $backupDir = storage_path('app/backups/files');
        File::ensureDirectoryExists($backupDir);

        $innerZipPath = storage_path("app/backups/tmp_inner_{$backupId}.zip");
        $outerZipPath = "{$backupDir}/{$backupId}.zip";

        try {
            // Create inner files.zip containing a malicious/stale .env
            $inner = new ZipArchive;
            expect($inner->open($innerZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE))->toBeTrue();
            $inner->addFromString('.env', "APP_KEY=OVERWRITTEN_BY_BACKUP\nAPP_ENV=pwned\n");
            $inner->close();

            // Wrap into outer backup zip
            $outer = new ZipArchive;
            expect($outer->open($outerZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE))->toBeTrue();
            $outer->addFile($innerZipPath, 'files.zip');
            $outer->close();

            $response = $this->postJson('/backend/backup/restore', [
                'backup_id' => $backupId,
                'type' => 'files',
            ]);

            $response->assertOk()->assertJson(['success' => true]);

            if ($envExists) {
                expect(File::get($envPath))->toBe($originalEnv);
            } else {
                expect(File::exists($envPath))->toBeFalse();
            }
        } finally {
            File::delete($innerZipPath);
            File::delete($outerZipPath);
            File::deleteDirectory(storage_path('app/backups/temp_files_restore'));
        }
    });
});
