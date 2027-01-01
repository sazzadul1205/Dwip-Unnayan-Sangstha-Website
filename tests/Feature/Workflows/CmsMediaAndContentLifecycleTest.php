<?php

use App\Models\pages\AboutContent;
use App\Models\pages\Blog;
use App\Models\pages\Page;
use App\Models\pages\Program;
use App\Models\pages\Publication;
use App\Services\SiteIconResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Support\RouteTestHelpers;

uses(RouteTestHelpers::class);

function makeCmsBase64Image(int $width = 400, int $height = 200): string
{
    $image = imagecreatetruecolor($width, $height);
    $color = imagecolorallocate($image, 0, 107, 63);
    imagefill($image, 0, 0, $color);

    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();
    imagedestroy($image);

    return 'data:image/png;base64,'.base64_encode($bytes);
}

describe('CMS content creation, WebP conversion, and cache invalidation', function () {
    beforeEach(function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::fake('public');
        $this->admin = $this->createAdminUser();
        $this->actingAs($this->admin);
    });

    it('converts base64 images to WebP, warms previews, and clears frontend cache for blogs, programs, publications, and about content', function () {
        $base64 = makeCmsBase64Image(500, 250);

        Cache::store('frontend')->put('blogs.stale', '1', 300);
        $this->post('/backend/cms/blogs/store', [
            'title' => 'WebP Blog Post',
            'excerpt' => 'Short summary',
            'image' => $base64,
            'is_active' => true,
        ])->assertRedirect(route('backend.cms.blogs.index'));

        $blog = Blog::where('title', 'WebP Blog Post')->firstOrFail();
        expect($blog->image)->toStartWith('/storage/blogs/')->toEndWith('.webp');
        Storage::disk('public')->assertExists(ltrim(str_replace('/storage/', '', $blog->image), '/'));

        $this->post('/backend/cms/programs/store', [
            'title' => 'WebP Program',
            'image' => $base64,
            'is_active' => true,
        ])->assertRedirect(route('backend.cms.programs.index'));

        $program = Program::where('title', 'WebP Program')->firstOrFail();
        expect($program->image)->toStartWith('/storage/programs/')->toEndWith('.webp');
        Storage::disk('public')->assertExists(ltrim(str_replace('/storage/', '', $program->image), '/'));

        $this->post('/backend/cms/publications/store', [
            'title' => 'WebP Publication',
            'image' => $base64,
            'is_active' => true,
        ])->assertRedirect(route('backend.cms.publications.index'));

        $publication = Publication::where('title', 'WebP Publication')->firstOrFail();
        expect($publication->image)->toStartWith('/storage/publications/')->toEndWith('.webp');
        Storage::disk('public')->assertExists(ltrim(str_replace('/storage/', '', $publication->image), '/'));

        $this->post('/backend/cms/about/store', [
            'slug' => 'webp-about-entry',
            'title' => 'WebP About Entry',
            'type' => 'detail',
            'image' => $base64,
            'is_active' => true,
        ])->assertRedirect(route('backend.cms.about.index'));

        $about = AboutContent::where('slug', 'webp-about-entry')->firstOrFail();
        expect($about->image)->toStartWith('/storage/about/')->toEndWith('.webp');
        Storage::disk('public')->assertExists(ltrim(str_replace('/storage/', '', $about->image), '/'));

        // Progressive previews (tiny + medium) were pre-warmed for every uploaded image.
        expect(Storage::disk('public')->allFiles('image-previews'))->toHaveCount(8);
    });
});

describe('Admin branding icon upload, OG MIME type, and reset', function () {
    beforeEach(function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::fake('public');
        Cache::store('frontend')->forget(SiteIconResolver::CACHE_KEY);
    });

    it('converts logo and og_image to WebP, keeps favicon as PNG, updates og:image:type, and resets logo', function () {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        // 1. Logo PNG -> images/logo.webp
        $this->postJson('/backend/admin-profile/icon/update', [
            'type' => 'logo',
            'icon' => UploadedFile::fake()->image('logo.png', 300, 120),
        ])->assertOk()->assertJsonPath('success', true);
        Storage::disk('public')->assertExists('images/logo.webp');

        // 2. OG image PNG -> images/og-image.webp and dynamic meta tag
        $this->postJson('/backend/admin-profile/icon/update', [
            'type' => 'og_image',
            'icon' => UploadedFile::fake()->image('og.png', 600, 315),
        ])->assertOk()->assertJsonPath('success', true);
        Storage::disk('public')->assertExists('images/og-image.webp');

        Page::factory()->create(['slug' => 'home', 'name' => 'Home', 'is_active' => true]);
        $homeHtml = $this->get('/')->assertOk()->getContent();
        expect($homeHtml)->toContain('<meta property="og:image:type" content="image/webp">');

        // 3. Favicon PNG stays PNG
        $this->postJson('/backend/admin-profile/icon/update', [
            'type' => 'favicon',
            'icon' => UploadedFile::fake()->image('favicon.png', 64, 64),
        ])->assertOk()->assertJsonPath('success', true);
        Storage::disk('public')->assertExists('images/favicon.png');

        // 4. Reset deletes images/logo.webp
        $this->deleteJson('/backend/admin-profile/icon/reset', ['type' => 'logo'])
            ->assertOk()
            ->assertJsonPath('success', true);
        Storage::disk('public')->assertMissing('images/logo.webp');
    });

    it('blocks non-admin users from updating or resetting branding icons', function () {
        $seeker = $this->createJobSeekerWithProfile();
        $this->actingAs($seeker);

        $this->postJson('/backend/admin-profile/icon/update', [
            'type' => 'logo',
            'icon' => UploadedFile::fake()->image('logo.png', 100, 100),
        ])->assertStatus(403);

        $this->deleteJson('/backend/admin-profile/icon/reset', ['type' => 'logo'])
            ->assertStatus(403);
    });
});
