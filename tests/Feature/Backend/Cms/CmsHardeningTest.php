<?php

use App\Http\Middleware\SanitizeInput;
use App\Models\JobListing;
use App\Models\pages\Blog;
use App\Models\pages\CustomSectionData;
use App\Models\pages\Page;
use App\Models\pages\Program;
use App\Models\pages\SectionConfig;
use App\Models\pages\SharedData;
use App\Services\SiteIconResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

uses(Tests\Support\RouteTestHelpers::class);

beforeEach(function () {
    Cache::flush();
    Cache::store('frontend')->flush();
    $this->withoutVite();
});

describe('SanitizeInput middleware', function () {
    it('allows hex colors, anchors, CSS custom properties, and CSS comments', function () {
        $middleware = new SanitizeInput;
        $request = Request::create('/backend/cms/sections/update/1', 'PUT', [
            'custom_props' => [
                'bgColor' => '#006B3F',
                'anchor' => '#about-section',
                'varRef' => 'var(--dus-primary)',
                'note' => '/* spacing helper */',
            ],
        ]);
        $request->setUserResolver(fn () => $this->createAdminUser());

        $response = $middleware->handle($request, fn () => response('OK', 200));
        expect($response->getStatusCode())->toBe(200);
    });

    it('blocks SQL injection in query parameters', function () {
        $middleware = new SanitizeInput;
        $request = Request::create('/api/jobs?search=1%20UNION%20SELECT%20password%20FROM%20users', 'GET');

        $response = $middleware->handle($request, fn () => response('OK', 200));
        expect($response->getStatusCode())->toBe(400);
    });

    it('blocks script tag XSS in request body and JSON payloads', function () {
        $middleware = new SanitizeInput;

        $formRequest = Request::create('/newsletter/subscribe', 'POST', [
            'email' => '<script>alert(1)</script>@example.com',
        ]);
        expect($middleware->handle($formRequest, fn () => response('OK', 200))->getStatusCode())->toBe(400);

        $jsonRequest = Request::create(
            '/newsletter/subscribe',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['name' => '<script>alert(1)</script>'])
        );
        expect($middleware->handle($jsonRequest, fn () => response('OK', 200))->getStatusCode())->toBe(400);
    });
});

describe('CMS Page & Section hardening', function () {
    it('migrates sections and custom data when renaming a non-protected page slug', function () {
        $user = $this->createAdminUser();
        $this->actingAs($user);

        $page = Page::factory()->create(['slug' => 'old-campaign', 'name' => 'Old Campaign']);
        $section = SectionConfig::factory()->create([
            'page_slug' => 'old-campaign',
            'section_key' => 'hero',
            'component' => 'PageBannerSection',
            'data_table' => 'custom_section_data',
        ]);
        CustomSectionData::create([
            'page_slug' => 'old-campaign',
            'section_key' => 'hero',
            'data' => ['content' => ['title' => ['text' => 'Campaign Hero']]],
            'is_active' => true,
        ]);

        $response = $this->put("/backend/cms/pages/update/{$page->id}", [
            'slug' => 'new-campaign',
            'name' => 'New Campaign',
            'title' => 'New Campaign',
            'is_active' => true,
        ]);

        $response->assertRedirect();
        expect($section->fresh()->page_slug)->toBe('new-campaign');
        $this->assertDatabaseHas('custom_section_data', [
            'page_slug' => 'new-campaign',
            'section_key' => 'hero',
        ]);
    });

    it('rejects reserved and invalid page slugs', function () {
        $user = $this->createAdminUser();
        $this->actingAs($user);

        $this->post('/backend/cms/pages/store', [
            'slug' => 'admin',
            'name' => 'Admin Override',
        ])->assertSessionHasErrors('slug');

        $this->post('/backend/cms/pages/store', [
            'slug' => 'bad/slug with spaces',
            'name' => 'Bad Slug',
        ])->assertSessionHasErrors('slug');
    });

    it('prevents renaming the slug of a protected page', function () {
        $user = $this->createAdminUser();
        $this->actingAs($user);

        $home = Page::factory()->create(['slug' => 'home', 'name' => 'Home']);

        $this->put("/backend/cms/pages/update/{$home->id}", [
            'slug' => 'home-moved',
            'name' => 'Home',
            'is_active' => true,
        ])->assertSessionHas('error');

        expect($home->fresh()->slug)->toBe('home');
    });

    it('migrates CustomSectionData when section_key is renamed', function () {
        $user = $this->createAdminUser();
        $this->actingAs($user);

        Page::factory()->create(['slug' => 'about-test']);
        $section = SectionConfig::factory()->create([
            'page_slug' => 'about-test',
            'section_key' => 'old_key',
            'component' => 'TextContentSection',
            'data_table' => 'custom_section_data',
        ]);
        CustomSectionData::create([
            'page_slug' => 'about-test',
            'section_key' => 'old_key',
            'data' => ['content' => ['html' => '<p>Hello</p>']],
            'is_active' => true,
        ]);

        $this->put("/backend/cms/sections/update/{$section->id}", [
            'section_key' => 'new_key',
            'component' => 'TextContentSection',
            'data_table' => 'custom_section_data',
            'is_enabled' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('custom_section_data', [
            'page_slug' => 'about-test',
            'section_key' => 'new_key',
        ]);
    });

    it('rejects path-traversal section_key and unknown component names', function () {
        $user = $this->createAdminUser();
        $this->actingAs($user);

        $page = Page::factory()->create(['slug' => 'security-test']);

        $this->post('/backend/cms/sections', [
            'page_id' => $page->id,
            'component' => 'HomeBanner',
            'section_key' => '../../evil',
            'data_table' => 'custom_section_data',
        ])->assertSessionHasErrors('section_key');

        $this->post('/backend/cms/sections', [
            'page_id' => $page->id,
            'component' => 'NonExistentComponent',
            'section_key' => 'valid_key',
            'data_table' => 'custom_section_data',
        ])->assertSessionHasErrors('component');
    });

    it('stores SharedData as clean JSON array (no double encoding) and rejects SVG', function () {
        Storage::fake('public');
        $user = $this->createAdminUser();
        $this->actingAs($user);

        $shared = SharedData::factory()->create([
            'type' => 'topbar',
            'data' => ['phone' => '+880123'],
            'is_active' => true,
        ]);

        $this->put("/backend/cms/shared/update/{$shared->id}", [
            'data' => ['phone' => '+880999', 'email' => 'info@dus.org'],
            'is_active' => true,
        ])->assertRedirect();

        $fresh = $shared->fresh();
        expect($fresh->data)->toBeArray()
            ->and($fresh->data['phone'] ?? null)->toBe('+880999');

        $svg = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $this->put("/backend/cms/shared/update/{$shared->id}", [
            'data' => ['logo' => ['src' => $svg]],
            'is_active' => true,
        ])->assertSessionHasErrors('data');
    });
});

describe('Public Content API & Frontend detail pages', function () {
    it('excludes soft-deleted rows from public ContentApiController endpoints', function () {
        $activePage = Page::factory()->create(['slug' => 'visible-page', 'is_active' => true]);
        $deletedPage = Page::factory()->create(['slug' => 'deleted-page', 'is_active' => true]);
        $deletedPage->delete();

        $activeBlog = Blog::factory()->create(['slug' => 'visible-blog', 'is_active' => true]);
        $deletedBlog = Blog::factory()->create(['slug' => 'deleted-blog', 'is_active' => true]);
        $deletedBlog->delete();

        $activeProgram = Program::factory()->create(['slug' => 'visible-program', 'is_active' => true]);
        $deletedProgram = Program::factory()->create(['slug' => 'deleted-program', 'is_active' => true]);
        $deletedProgram->delete();

        $activeJob = JobListing::factory()->create(['slug' => 'visible-job', 'is_active' => true]);
        $deletedJob = JobListing::factory()->create(['slug' => 'deleted-job', 'is_active' => true]);
        $deletedJob->delete();

        expect(collect($this->getJson('/data/pages.json')->assertOk()->json('data'))->pluck('slug'))
            ->toContain($activePage->slug)
            ->not->toContain($deletedPage->slug);

        expect(collect($this->getJson('/data/blogs.json')->assertOk()->json('data'))->pluck('slug'))
            ->toContain($activeBlog->slug)
            ->not->toContain($deletedBlog->slug);

        expect(collect($this->getJson('/data/programs.json')->assertOk()->json('data'))->pluck('slug'))
            ->toContain($activeProgram->slug)
            ->not->toContain($deletedProgram->slug);

        expect(collect($this->getJson('/data/jobs.json')->assertOk()->json('data'))->pluck('slug'))
            ->toContain($activeJob->slug)
            ->not->toContain($deletedJob->slug);
    });

    it('filters related blogs excluding the current blog on /blog/{slug}', function () {
        Page::factory()->create(['slug' => 'blog', 'name' => 'Blog', 'is_active' => true]);
        Page::factory()->create(['slug' => 'blog-details', 'name' => 'Blog Details', 'is_active' => true]);
        SectionConfig::factory()->create([
            'page_slug' => 'blog-details',
            'section_key' => 'related-blogs',
            'component' => 'BlogSection',
            'data_table' => 'blogs',
            'data_key' => 'relatedBlogsData',
            'prop_name' => 'data',
            'display_order' => 1,
            'is_enabled' => true,
        ]);

        $current = Blog::factory()->create(['slug' => 'current-post', 'title' => 'Current Post', 'is_featured' => false, 'is_active' => true]);
        $other = Blog::factory()->create(['slug' => 'other-post', 'title' => 'Other Post', 'is_featured' => false, 'is_active' => true]);

        $this->get("/blog/{$current->slug}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Frontend/BlogDetails/BlogDetails')
                ->where('pageTitle', 'Current Post - DUS')
                ->has('pageData.relatedBlogsData', 1)
                ->where('pageData.relatedBlogsData.0.slug', $other->slug));
    });

    it('renders job details on /jobs/{slug} without false NotFound', function () {
        Page::factory()->create(['slug' => 'jobs', 'name' => 'Jobs', 'is_active' => true]);
        Page::factory()->create(['slug' => 'jobs-details', 'name' => 'Job Details', 'is_active' => true]);
        SectionConfig::factory()->create([
            'page_slug' => 'jobs-details',
            'section_key' => 'job-details',
            'component' => 'TextContentSection',
            'data_table' => 'job_details',
            'data_key' => 'jobData',
            'prop_name' => 'data',
            'display_order' => 1,
            'is_enabled' => true,
        ]);

        $job = JobListing::factory()->create(['slug' => 'senior-officer', 'title' => 'Senior Officer', 'is_active' => true]);

        $this->get("/jobs/{$job->slug}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Frontend/GenericPage')
                ->where('notFound', false)
                ->where('pageTitle', 'Senior Officer - DUS')
                ->where('pageData.jobData.slug', 'senior-officer'));
    });

    it('emits per-request CSP nonce in production and avoids inline onerror in preloader', function () {
        app()->detectEnvironment(fn () => 'production');
        Page::factory()->create(['slug' => 'home', 'name' => 'Home', 'is_active' => true]);

        $response = $this->get('/');
        $response->assertOk();

        $csp = (string) $response->headers->get('Content-Security-Policy');
        expect($csp)->toMatch("/script-src 'self' 'nonce-([^']+)'/");

        preg_match("/'nonce-([^']+)'/", $csp, $matches);
        $nonce = $matches[1] ?? '';

        $html = $response->getContent();
        expect($nonce)->not->toBe('')
            ->and($html)->toContain('nonce="'.$nonce.'"')
            ->and($html)->toContain('<meta name="csp-nonce" content="'.$nonce.'">')
            ->and($html)->not->toContain('onerror=');
    });

    it('caches site icons via SiteIconResolver in the frontend cache store', function () {
        $resolver = app(SiteIconResolver::class);
        $first = $resolver->resolve();

        expect(Cache::store('frontend')->has(SiteIconResolver::CACHE_KEY))->toBeTrue()
            ->and($first)->toHaveKeys(['favicon', 'preloader', 'og_image', 'schema_logo']);

        $second = $resolver->resolve();
        expect($second)->toBe($first);
    });
});
