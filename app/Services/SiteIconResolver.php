<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Resolves and caches site branding icons in the dedicated `frontend` file cache store.
 *
 * Replaces dozens of uncached Storage::disk('public')->exists() calls inside app.blade.php
 * on every single page load.
 */
class SiteIconResolver
{
    public const CACHE_KEY = 'site_icons';

    public const CACHE_TTL_SECONDS = 3600;

    /**
     * Resolve all branding icon URLs from cache (or scan public/images once per hour).
     *
     * @return array{
     *     favicon: string|null,
     *     favicon_png: string|null,
     *     favicon_svg: string|null,
     *     apple_touch: string|null,
     *     preloader: string,
     *     og_image: string,
     *     site_icon: string|null,
     *     logo: string|null,
     *     schema_logo: string
     * }
     */
    public function resolve(): array
    {
        $cached = Cache::store('frontend')->get(self::CACHE_KEY);
        if (is_array($cached) && array_key_exists('preloader', $cached) && array_key_exists('og_image', $cached)) {
            return $cached;
        }

        $icons = $this->scanDisk();
        Cache::store('frontend')->put(self::CACHE_KEY, $icons, self::CACHE_TTL_SECONDS);

        return $icons;
    }

    /**
     * Clear the cached site icons after an admin icon upload or reset.
     */
    public static function clearCache(): void
    {
        Cache::store('frontend')->forget(self::CACHE_KEY);
    }

    /**
     * Scan `public/images` for branding icon files and build versioned URLs.
     *
     * @return array{
     *     favicon: string|null,
     *     favicon_png: string|null,
     *     favicon_svg: string|null,
     *     apple_touch: string|null,
     *     preloader: string,
     *     og_image: string,
     *     site_icon: string|null,
     *     logo: string|null,
     *     schema_logo: string
     * }
     */
    private function scanDisk(): array
    {
        $disk = Storage::disk('public');
        $path = 'images/';
        $extensions = ['png', 'svg', 'ico', 'jpg', 'jpeg', 'webp'];

        $find = function (string $prefix, ?string $default = null) use ($disk, $path, $extensions): ?string {
            foreach ($extensions as $ext) {
                $file = $path.$prefix.'.'.$ext;
                if ($disk->exists($file)) {
                    $mtime = $disk->lastModified($file);

                    return asset('storage/'.$file).'?v='.$mtime;
                }
            }

            return $default;
        };

        $favicon = $find('favicon');
        $faviconPng = $disk->exists('images/favicon.png')
            ? asset('storage/images/favicon.png?v='.$disk->lastModified('images/favicon.png'))
            : null;
        $faviconSvg = $disk->exists('images/favicon.svg')
            ? asset('storage/images/favicon.svg?v='.$disk->lastModified('images/favicon.svg'))
            : null;
        $appleTouch = $find('apple-touch-icon');
        $preloader = $find('preloader', asset('images/icon.png')) ?? asset('images/icon.png');
        $ogImage = $find('og-image') ?? asset('images/icon.png');
        $siteIcon = $find('icon');
        $logo = $find('logo');
        $schemaLogo = $logo ?? asset('images/icon.png');

        return [
            'favicon' => $favicon,
            'favicon_png' => $faviconPng,
            'favicon_svg' => $faviconSvg,
            'apple_touch' => $appleTouch,
            'preloader' => $preloader,
            'og_image' => $ogImage,
            'site_icon' => $siteIcon,
            'logo' => $logo,
            'schema_logo' => $schemaLogo,
        ];
    }
}
