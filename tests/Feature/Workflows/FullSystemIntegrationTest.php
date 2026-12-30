<?php

use App\Models\JobListing;
use App\Models\pages\Blog;
use App\Models\pages\CustomSectionData;
use App\Models\pages\Page;
use App\Models\pages\SectionConfig;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Support\RouteTestHelpers;

uses(RouteTestHelpers::class);

function makeIntegrationPngBase64(int $width = 800, int $height = 400): string
{
    $image = imagecreatetruecolor($width, $height);
    $color = imagecolorallocate($image, 12, 92, 160);
    imagefill($image, 0, 0, $color);

    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();
    imagedestroy($image);

    return 'data:image/png;base64,'.base64_encode($bytes);
}

describe('Full-system end-to-end integration', function () {
    it('serves health, sitemap, unauthorized, and graceful missing-page responses', function () {
        $this->get('/up')->assertOk();
        $this->get('/sitemap')->assertOk();
        $this->get('/unauthorized')->assertOk();

        $missing = $this->get('/this-page-definitely-does-not-exist-xyz');
        expect($missing->status())->toBeIn([200, 404]);
    });

    it('renders HtmlCssSection on home page under strict production CSP with matching meta nonce', function () {
        $originalEnv = app()->environment();
        app()->detectEnvironment(fn () => 'production');

        try {
            Page::factory()->create([
                'slug' => 'home',
                'name' => 'Home',
                'title' => 'Home',
                'is_active' => true,
            ]);

            SectionConfig::create([
                'page_slug' => 'home',
                'section_key' => 'custom-hero',
                'component' => 'HtmlCssSection',
                'data_table' => 'custom_section_data',
                'data_key' => 'custom-hero',
                'prop_name' => 'data',
                'display_order' => 0,
                'is_enabled' => true,
            ]);

            CustomSectionData::create([
                'page_slug' => 'home',
                'section_key' => 'custom-hero',
                'data' => [
                    'html' => '<div class="hero" style="color: #fff"><h2>Hello DUS</h2></div>',
                    'css' => '.hero { padding: 24px; background: #0f172a; }',
                    'scopeCss' => true,
                ],
            ]);

            $response = $this->get('/');
            $response->assertOk();

            $csp = (string) $response->headers->get('Content-Security-Policy');
            expect($csp)->toContain('nonce-')
                ->and($csp)->not->toContain("'unsafe-inline'")
                ->and($csp)->not->toContain("'unsafe-eval'")
                ->and($response->headers->get('X-Frame-Options'))->toBe('DENY')
                ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');

            preg_match("/'nonce-([^']+)'/", $csp, $matches);
            $nonce = $matches[1] ?? '';
            expect($nonce)->not->toBe('')
                ->and($response->getContent())->toContain('<meta name="csp-nonce" content="'.$nonce.'">');
        } finally {
            app()->detectEnvironment(fn () => $originalEnv);
        }
    });

    it('completes the full upload -> WebP -> progressive preview stages -> delete lifecycle', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::fake('public');

        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        // 1. Upload PNG -> automatically converted to WebP & warmed
        $upload = $this->postJson('/backend/cms/upload-editor-image', [
            'image' => makeIntegrationPngBase64(800, 400),
        ])->assertOk();

        $url = (string) $upload->json('url');
        expect($url)->toStartWith('/storage/editor-images/')->toEndWith('.webp');

        $relativePath = ltrim(str_replace('/storage/', '', $url), '/');
        Storage::disk('public')->assertExists($relativePath);

        // 2. Serve all three progressive preview stages
        $tiny = $this->get("/image-preview/{$relativePath}?stage=tiny")->assertOk();
        expect($tiny->headers->get('Content-Type'))->toBe('image/webp');
        expect(getimagesizefromstring($tiny->streamedContent())[0])->toBe(32);

        $low = $this->get("/image-preview/{$relativePath}")->assertOk();
        expect($low->headers->get('Content-Type'))->toBe('image/webp');
        expect(getimagesizefromstring($low->streamedContent())[0])->toBe(96);

        $medium = $this->get("/image-preview/{$relativePath}?stage=medium")->assertOk();
        expect($medium->headers->get('Content-Type'))->toBe('image/webp');
        expect(getimagesizefromstring($medium->streamedContent())[0])->toBe(480);

        // 3. Delete uploaded image -> preview endpoint returns 404
        $this->deleteJson('/backend/cms/editor-image', ['urls' => [$url]])
            ->assertOk()
            ->assertJson(['success' => true]);

        Storage::disk('public')->assertMissing($relativePath);
        $this->get("/image-preview/{$relativePath}?stage=tiny")->assertNotFound();
    });

    it('returns clean JSON from public API endpoints and excludes soft-deleted items', function () {
        $liveBlog = Blog::factory()->create(['is_active' => true, 'title' => 'Live Story']);
        $deletedBlog = Blog::factory()->create(['is_active' => true, 'title' => 'Deleted Story']);
        $deletedBlog->delete();

        $liveJob = JobListing::factory()->create(['is_active' => true, 'title' => 'Coastal Coordinator']);
        $deletedJob = JobListing::factory()->create(['is_active' => true, 'title' => 'Old Removed Role']);
        $deletedJob->delete();

        foreach (['/api/blogs', '/api/programs', '/api/publications', '/api/pages', '/api/jobs'] as $endpoint) {
            $this->getJson($endpoint)->assertOk();
        }

        $blogsJson = $this->get('/api/blogs')->getContent();
        expect($blogsJson)->toContain($liveBlog->title)
            ->and($blogsJson)->not->toContain($deletedBlog->title);

        $jobsJson = $this->get('/api/jobs')->getContent();
        expect($jobsJson)->toContain($liveJob->title)
            ->and($jobsJson)->not->toContain($deletedJob->title);
    });

    it('enforces guest, job-seeker, and employer access boundaries', function () {
        // Guests are redirected or rejected on protected admin routes.
        foreach ([
            '/dashboard',
            '/backend/cms/pages',
            '/backend/users',
            '/backend/roles',
            '/backend/audit-logs',
            '/backend/backup',
        ] as $adminRoute) {
            expect($this->get($adminRoute)->status())->toBeIn([302, 401, 403]);
        }

        // Job-seekers cannot access admin CMS or user management.
        $seeker = $this->createJobSeekerWithProfile();
        $this->actingAs($seeker);
        expect($this->get('/backend/cms/pages')->status())->toBeIn([302, 403]);
        expect($this->get('/backend/users')->status())->toBeIn([302, 403]);
        expect($this->get('/backend/backup')->status())->toBeIn([302, 403]);

        // Employers can view and update their own profile.
        $employerRole = Role::firstOrCreate(
            ['slug' => 'employer'],
            ['name' => 'Employer', 'level' => 50, 'is_active' => true]
        );
        $employer = User::factory()->create(['email_verified_at' => now()]);
        $employer->roles()->attach($employerRole->id);
        $this->actingAs($employer);

        expect($this->get('/backend/employer/profile/edit')->status())->toBeIn([200, 302]);
        expect($this->patch('/backend/employer/profile', ['name' => 'Updated HR'])->status())->toBeIn([200, 302]);
    });
});
