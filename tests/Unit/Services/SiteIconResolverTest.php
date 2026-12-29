<?php

use App\Services\SiteIconResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    SiteIconResolver::clearCache();
    $this->resolver = new SiteIconResolver;
});

afterEach(function () {
    SiteIconResolver::clearCache();
});

describe('SiteIconResolver', function () {
    it('returns fallback defaults when no icons exist on disk', function () {
        $icons = $this->resolver->resolve();

        expect($icons['favicon'])->toBeNull()
            ->and($icons['logo'])->toBeNull()
            ->and($icons['preloader'])->toContain('images/icon.png')
            ->and($icons['og_image'])->toContain('images/icon.png')
            ->and($icons['schema_logo'])->toContain('images/icon.png');
    });

    it('discovers uploaded icons with version query strings, caches them, and refreshes after clearCache', function () {
        Storage::disk('public')->put('images/favicon.png', 'png-bytes');
        Storage::disk('public')->put('images/logo.png', 'logo-bytes');

        $first = $this->resolver->resolve();
        expect($first['favicon'])->toContain('storage/images/favicon.png?v=')
            ->and($first['favicon_png'])->toContain('storage/images/favicon.png?v=')
            ->and($first['logo'])->toContain('storage/images/logo.png?v=')
            ->and($first['schema_logo'])->toBe($first['logo'])
            ->and(Cache::store('frontend')->has(SiteIconResolver::CACHE_KEY))->toBeTrue();

        // Add preloader after caching — should still serve cached result until cleared
        Storage::disk('public')->put('images/preloader.png', 'preloader-bytes');
        $cached = $this->resolver->resolve();
        expect($cached['preloader'])->toBe($first['preloader']);

        // Clearing cache forces fresh scan
        SiteIconResolver::clearCache();
        $refreshed = $this->resolver->resolve();
        expect($refreshed['preloader'])->toContain('storage/images/preloader.png?v=');
    });
});
