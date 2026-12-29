<?php

use App\Services\CmsImageService;
use Illuminate\Support\Facades\Storage;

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
        default => throw new InvalidArgumentException("Unsupported format {$format}"),
    };
    $bytes = ob_get_clean();
    imagedestroy($image);

    $mime = $format === 'jpeg' ? 'image/jpeg' : "image/{$format}";

    return "data:{$mime};base64,".base64_encode($bytes);
}

beforeEach(function () {
    Storage::fake('public');
    $this->service = new CmsImageService;
});

describe('CmsImageService::storeBase64Image', function () {
    it('stores opaque PNG, JPEG, and GIF images and persists files to public storage', function () {
        $png = $this->service->storeBase64Image(makeBase64Raster('png', 120, 90), 'cms/banners');
        expect($png['url'])->toStartWith('/storage/cms/banners/')
            ->and(Storage::disk('public')->exists($png['path']))->toBeTrue()
            ->and($png['size'])->toBeGreaterThan(0)
            ->and($png['original_size'])->toBeGreaterThan(0)
            ->and(in_array($png['extension'], ['png', 'webp'], true))->toBeTrue();

        $jpeg = $this->service->storeBase64Image(makeBase64Raster('jpeg', 120, 90), 'cms/cards');
        expect(Storage::disk('public')->exists($jpeg['path']))->toBeTrue()
            ->and(in_array($jpeg['extension'], ['jpg', 'webp'], true))->toBeTrue();

        $gif = $this->service->storeBase64Image(makeBase64Raster('gif', 60, 60), 'cms/icons');
        expect($gif['extension'])->toBe('gif')
            ->and($gif['mime_type'])->toBe('image/gif')
            ->and(Storage::disk('public')->exists($gif['path']))->toBeTrue();
    });

    it('preserves PNG format when image contains alpha transparency', function () {
        $result = $this->service->storeBase64Image(
            makeBase64Raster('png', 60, 60, true),
            'cms/logos',
            CmsImageService::DEFAULT_MAX_BYTES,
            true
        );

        expect($result['extension'])->toBe('png')
            ->and($result['mime_type'])->toBe('image/png')
            ->and(Storage::disk('public')->exists($result['path']))->toBeTrue();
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
