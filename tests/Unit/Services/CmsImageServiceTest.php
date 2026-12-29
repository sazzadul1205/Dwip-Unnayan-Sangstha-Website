<?php

use App\Services\CmsImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;

/**
 * Generate a real base64-encoded raster image using GD.
 */
function makeBase64Raster(string $format, int $width = 80, int $height = 60, bool $transparent = false): string
{
    $image = imagecreatetruecolor($width, $height);
    if ($transparent && $format === 'png') {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $color = imagecolorallocatealpha($image, 0, 120, 200, 100);
        imagefill($image, 0, 0, $color);
    } else {
        $color = imagecolorallocate($image, 0, 107, 63);
        imagefill($image, 0, 0, $color);
    }

    ob_start();
    match ($format) {
        'png' => imagepng($image),
        'jpeg' => imagejpeg($image, null, 90),
        'gif' => imagegif($image),
        'bmp' => imagebmp($image),
        default => throw new InvalidArgumentException("Unsupported format {$format}"),
    };
    $bytes = ob_get_clean();
    imagedestroy($image);

    $mime = match ($format) {
        'jpeg' => 'image/jpeg',
        'bmp' => 'image/bmp',
        default => "image/{$format}",
    };

    return "data:{$mime};base64,".base64_encode($bytes);
}

/**
 * Minimal valid 2-frame animated GIF89a binary payload.
 */
function makeAnimatedGifBytes(): string
{
    return hex2bin(
        '474946383961' // GIF89a
        .'01000100800000' // 1x1, GCT flag
        .'000000ffffff' // 2-color GCT
        .'21ff0b4e45545343415045322e300301000000' // Netscape 2.0 loop block
        .'21f904040a000000' // Frame 1 GCE
        .'2c0000000001000100000202440100' // Frame 1 image data
        .'21f904040a000000' // Frame 2 GCE
        .'2c00000000010001000002024c0100' // Frame 2 image data
        .'3b' // Trailer
    );
}

beforeEach(function () {
    Storage::fake('public');
    $this->service = new CmsImageService;
});

describe('CmsImageService::storeBase64Image', function () {
    it('converts opaque PNG, JPEG, BMP, and static GIF base64 uploads to WebP and warms progressive previews', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        $png = $this->service->storeBase64Image(makeBase64Raster('png', 600, 300), 'cms/banners');
        expect($png['url'])->toStartWith('/storage/cms/banners/')
            ->and($png['url'])->toEndWith('.webp')
            ->and($png['extension'])->toBe('webp')
            ->and($png['mime_type'])->toBe('image/webp')
            ->and(Storage::disk('public')->exists($png['path']))->toBeTrue()
            ->and(Storage::disk('public')->allFiles('image-previews'))->toHaveCount(2);

        $jpeg = $this->service->storeBase64Image(makeBase64Raster('jpeg', 120, 90), 'cms/cards');
        expect($jpeg['extension'])->toBe('webp')
            ->and($jpeg['mime_type'])->toBe('image/webp')
            ->and(Storage::disk('public')->exists($jpeg['path']))->toBeTrue();

        $gif = $this->service->storeBase64Image(makeBase64Raster('gif', 60, 60), 'cms/icons');
        expect($gif['extension'])->toBe('webp')
            ->and($gif['mime_type'])->toBe('image/webp')
            ->and(Storage::disk('public')->exists($gif['path']))->toBeTrue();

        if (function_exists('imagebmp')) {
            $bmp = $this->service->storeBase64Image(makeBase64Raster('bmp', 120, 90), 'cms/bmp');
            expect($bmp['extension'])->toBe('webp')
                ->and($bmp['mime_type'])->toBe('image/webp')
                ->and(Storage::disk('public')->exists($bmp['path']))->toBeTrue();
        }
    });

    it('converts transparent PNG to WebP while preserving alpha transparency', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        $result = $this->service->storeBase64Image(
            makeBase64Raster('png', 60, 60, true),
            'cms/logos',
            CmsImageService::DEFAULT_MAX_BYTES,
            true
        );

        expect($result['extension'])->toBe('webp')
            ->and($result['mime_type'])->toBe('image/webp')
            ->and(Storage::disk('public')->exists($result['path']))->toBeTrue();

        $manager = new ImageManager(new GdDriver);
        $decoded = $manager->read(Storage::disk('public')->get($result['path']));
        $pixel = $decoded->pickColor(10, 10);
        expect($pixel->isTransparent())->toBeTrue()
            ->and($pixel->alpha()->value())->toBeLessThan(255);
    });

    it('preserves animated GIFs without flattening animation frames', function () {
        $animated = 'data:image/gif;base64,'.base64_encode(makeAnimatedGifBytes());
        $result = $this->service->storeBase64Image($animated, 'cms/animated');

        expect($result['extension'])->toBe('gif')
            ->and($result['mime_type'])->toBe('image/gif')
            ->and(Storage::disk('public')->exists($result['path']))->toBeTrue();
    });

    it('scales oversized images down to 1920px wide and stores them as WebP', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        $result = $this->service->storeBase64Image(makeBase64Raster('jpeg', 2400, 1200), 'cms/hero');
        $dims = getimagesizefromstring(Storage::disk('public')->get($result['path']));

        expect($result['extension'])->toBe('webp')
            ->and($dims[0])->toBe(1920)
            ->and($dims[1])->toBe(960);
    });

    it('rejects non-image strings, SVG, spoofed MIME payloads, invalid base64, and oversized images', function () {
        expect(fn () => $this->service->storeBase64Image('https://example.com/a.png', 'cms'))
            ->toThrow(InvalidArgumentException::class);

        $svgPayload = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        expect(fn () => $this->service->storeBase64Image($svgPayload, 'cms'))
            ->toThrow(InvalidArgumentException::class);

        $spoofedSvg = 'data:image/png;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>');
        expect(fn () => $this->service->storeBase64Image($spoofedSvg, 'cms'))
            ->toThrow(InvalidArgumentException::class);

        $spoofedPhp = 'data:image/jpeg;base64,'.base64_encode('<?php echo "owned"; ?>');
        expect(fn () => $this->service->storeBase64Image($spoofedPhp, 'cms'))
            ->toThrow(InvalidArgumentException::class);

        expect(fn () => $this->service->storeBase64Image('data:image/png;base64,!!!not-base64!!!', 'cms'))
            ->toThrow(InvalidArgumentException::class);

        expect(fn () => $this->service->storeBase64Image(makeBase64Raster('png', 100, 100), 'cms', 10))
            ->toThrow(InvalidArgumentException::class, 'Image too large');
    });
});

describe('CmsImageService::storeUploadedImage', function () {
    it('converts uploaded raster files to WebP, supports custom basename, and warms progressive previews', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        $file = UploadedFile::fake()->image('brand-logo.png', 600, 400);
        $stored = $this->service->storeUploadedImage($file, 'images', CmsImageService::DEFAULT_MAX_BYTES, true, 'logo');

        expect($stored['path'])->toBe('images/logo.webp')
            ->and($stored['url'])->toBe('/storage/images/logo.webp')
            ->and($stored['extension'])->toBe('webp')
            ->and($stored['mime_type'])->toBe('image/webp')
            ->and(Storage::disk('public')->exists('images/logo.webp'))->toBeTrue()
            ->and(Storage::disk('public')->allFiles('image-previews'))->toHaveCount(2);
    });

    it('rejects spoofed non-image uploaded files', function () {
        $fake = UploadedFile::fake()->createWithContent('avatar.png', '<?php echo "nope"; ?>');

        expect(fn () => $this->service->storeUploadedImage($fake, 'profile_photos'))
            ->toThrow(InvalidArgumentException::class);
    });
});

describe('CmsImageService::encodeToWebp pure GD fallback', function () {
    it('encodes opaque JPEG, transparent PNG, and oversized images using pure PHP GD without Intervention', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        $method = new ReflectionMethod($this->service, 'encodeWebpWithGd');
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        // Opaque JPEG -> WebP
        $jpegData = base64_decode(explode(',', makeBase64Raster('jpeg', 400, 200), 2)[1]);
        $jpegWebp = $method->invoke($this->service, $jpegData, 1920, 85);
        expect($jpegWebp)->toBeString()->not->toBe('')
            ->and(finfo_buffer($finfo, $jpegWebp))->toBe('image/webp');

        // Transparent PNG -> WebP preserving alpha
        $pngData = base64_decode(explode(',', makeBase64Raster('png', 80, 60, true), 2)[1]);
        $pngWebp = $method->invoke($this->service, $pngData, 1920, 85);
        expect($pngWebp)->toBeString()->not->toBe('')
            ->and(finfo_buffer($finfo, $pngWebp))->toBe('image/webp');
        $decoded = imagecreatefromstring($pngWebp);
        $rgba = imagecolorsforindex($decoded, imagecolorat($decoded, 10, 10));
        imagedestroy($decoded);
        expect($rgba['alpha'])->toBeGreaterThan(0);

        // Oversized (>1920px) -> scaled down to 1920px WebP
        $bigData = base64_decode(explode(',', makeBase64Raster('jpeg', 2400, 1200), 2)[1]);
        $bigWebp = $method->invoke($this->service, $bigData, 1920, 85);
        $dims = getimagesizefromstring($bigWebp);
        expect($dims[0])->toBe(1920)->and($dims[1])->toBe(960);

        // Public entry point works identically
        expect($this->service->encodeToWebp($jpegData, 1920, 85))->toBeString()->not->toBe('');
    });
});

describe('CmsImageService path normalization and deletion', function () {
    it('rejects traversal, backslashes, null bytes, and external URLs', function () {
        expect($this->service->normalizePublicRelativePath('/storage/../.env'))->toBeNull();
        expect($this->service->normalizePublicRelativePath('/storage/%2e%2e/secret.png'))->toBeNull();
        expect($this->service->normalizePublicRelativePath('/storage/a\\b.png'))->toBeNull();
        expect($this->service->normalizePublicRelativePath("/storage/a\0.png"))->toBeNull();
        expect($this->service->normalizePublicRelativePath('https://cdn.example.com/image.png'))->toBeNull();
        expect($this->service->normalizePublicRelativePath('data:image/png;base64,AAAA'))->toBeNull();
        expect($this->service->normalizePublicRelativePath('/storage/cms/hero.webp'))->toBe('cms/hero.webp');
    });

    it('refuses to delete protected storage directories', function () {
        foreach (['cvs/', 'applicant-cvs/', 'profile_photos/', 'applicant-photos/', 'backups/'] as $prefix) {
            $path = $prefix.'important.pdf';
            Storage::disk('public')->put($path, 'data');

            expect($this->service->deletePublicImage('/storage/'.$path))->toBeFalse();
            expect(Storage::disk('public')->exists($path))->toBeTrue();
        }
    });

    it('enforces allowedPrefixes when deleting public images', function () {
        Storage::disk('public')->put('editor-images/temp.webp', 'img');
        Storage::disk('public')->put('cms/keep.webp', 'img');

        expect($this->service->deletePublicImage('/storage/cms/keep.webp', ['editor-images/']))->toBeFalse();
        expect(Storage::disk('public')->exists('cms/keep.webp'))->toBeTrue();

        expect($this->service->deletePublicImage('/storage/editor-images/temp.webp', ['editor-images/']))->toBeTrue();
        expect(Storage::disk('public')->exists('editor-images/temp.webp'))->toBeFalse();
    });
});
