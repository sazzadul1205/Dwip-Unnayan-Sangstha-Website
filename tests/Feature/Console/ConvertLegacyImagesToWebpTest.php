<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function makeRasterBytes(string $format, int $width = 400, int $height = 200, bool $transparent = false): string
{
    $image = imagecreatetruecolor($width, $height);
    if ($transparent && $format === 'png') {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $color = imagecolorallocatealpha($image, 20, 120, 200, 100);
        imagefill($image, 0, 0, $color);
    } else {
        $color = imagecolorallocate($image, 10, 110, 70);
        imagefill($image, 0, 0, $color);
    }

    ob_start();
    match ($format) {
        'png' => imagepng($image),
        'jpeg' => imagejpeg($image, null, 90),
        default => throw new InvalidArgumentException("Unsupported format {$format}"),
    };
    $bytes = ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

function makeTestAnimatedGif(): string
{
    return hex2bin(
        '474946383961'
        .'01000100800000'
        .'000000ffffff'
        .'21ff0b4e45545343415045322e300301000000'
        .'21f904040a000000'
        .'2c0000000001000100000202440100'
        .'21f904040a000000'
        .'2c00000000010001000002024c0100'
        .'3b'
    );
}

describe('images:convert-webp command', function () {
    it('converts legacy raster images to WebP, updates DB references, preserves favicon and animated GIF, and warms previews', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::fake('public');

        Storage::disk('public')->put('Blogs/post.png', makeRasterBytes('png', 600, 300, true));
        Storage::disk('public')->put('banner/hero.jpg', makeRasterBytes('jpeg', 800, 400));
        Storage::disk('public')->put('images/favicon.png', makeRasterBytes('png', 64, 64));
        Storage::disk('public')->put('media/spinner.gif', makeTestAnimatedGif());

        DB::table('pages')->insert([
            'slug' => 'home',
            'name' => 'Home',
            'title' => 'Home',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $blogId = DB::table('blogs')->insertGetId([
            'slug' => 'test-blog',
            'title' => 'Test Blog',
            'image' => '/storage/Blogs/post.png',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sectionId = DB::table('custom_section_data')->insertGetId([
            'page_slug' => 'home',
            'section_key' => 'banner',
            'data' => json_encode(['src' => '/storage/banner/hero.jpg']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('images:convert-webp', ['--warm-previews' => true])
            ->assertExitCode(0);

        Storage::disk('public')->assertExists('Blogs/post.webp');
        Storage::disk('public')->assertMissing('Blogs/post.png');
        Storage::disk('public')->assertExists('banner/hero.webp');
        Storage::disk('public')->assertMissing('banner/hero.jpg');
        Storage::disk('public')->assertExists('images/favicon.png');
        Storage::disk('public')->assertMissing('images/favicon.webp');
        Storage::disk('public')->assertExists('media/spinner.gif');

        expect(DB::table('blogs')->where('id', $blogId)->value('image'))->toBe('/storage/Blogs/post.webp');
        expect(DB::table('custom_section_data')->where('id', $sectionId)->value('data'))
            ->toContain('banner\/hero.webp');
        expect(Storage::disk('public')->allFiles('image-previews'))->toHaveCount(4);
    });

    it('makes no file or DB changes during --dry-run', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::fake('public');
        Storage::disk('public')->put('Blogs/dry.jpg', makeRasterBytes('jpeg', 400, 200));

        $blogId = DB::table('blogs')->insertGetId([
            'slug' => 'dry-blog',
            'title' => 'Dry Blog',
            'image' => '/storage/Blogs/dry.jpg',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('images:convert-webp', ['--dry-run' => true])
            ->assertExitCode(0);

        Storage::disk('public')->assertExists('Blogs/dry.jpg');
        Storage::disk('public')->assertMissing('Blogs/dry.webp');
        expect(DB::table('blogs')->where('id', $blogId)->value('image'))->toBe('/storage/Blogs/dry.jpg');
    });

    it('updates DB references in --db-only mode when .webp siblings already exist', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::fake('public');
        Storage::disk('public')->put('Blogs/existing.webp', 'webp-placeholder');

        $blogId = DB::table('blogs')->insertGetId([
            'slug' => 'db-only-blog',
            'title' => 'DB Only Blog',
            'image' => '/storage/Blogs/existing.png',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('images:convert-webp', ['--db-only' => true])
            ->assertExitCode(0);

        expect(DB::table('blogs')->where('id', $blogId)->value('image'))->toBe('/storage/Blogs/existing.webp');
    });

    it('processes images incrementally when --limit is provided', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::fake('public');
        Storage::disk('public')->put('Blogs/a.jpg', makeRasterBytes('jpeg', 400, 200));
        Storage::disk('public')->put('Blogs/b.png', makeRasterBytes('png', 400, 200));

        $this->artisan('images:convert-webp', ['--limit' => 1])
            ->assertExitCode(0);

        $webpAfterFirstRun = array_filter(
            Storage::disk('public')->allFiles('Blogs'),
            fn (string $path) => str_ends_with($path, '.webp')
        );
        expect($webpAfterFirstRun)->toHaveCount(1);

        $this->artisan('images:convert-webp', ['--limit' => 1])
            ->assertExitCode(0);

        Storage::disk('public')->assertExists('Blogs/a.webp');
        Storage::disk('public')->assertExists('Blogs/b.webp');
        Storage::disk('public')->assertMissing('Blogs/a.jpg');
        Storage::disk('public')->assertMissing('Blogs/b.png');
    });
});
