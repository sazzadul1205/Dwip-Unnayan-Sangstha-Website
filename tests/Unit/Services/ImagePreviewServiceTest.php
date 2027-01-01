<?php

use App\Services\ImagePreviewService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

function makePreviewTestRaster(string $format, int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    $color = imagecolorallocate($image, 24, 118, 175);
    imagefill($image, 0, 0, $color);

    ob_start();
    match ($format) {
        'jpeg' => imagejpeg($image, null, 90),
        'png' => imagepng($image),
        default => throw new InvalidArgumentException("Unsupported format: {$format}"),
    };
    $bytes = ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

beforeEach(function () {
    Storage::fake('public');
    $this->service = new ImagePreviewService;
});

describe('ImagePreviewService', function () {
    it('serves and separately caches tiny, low, and medium WebP previews with immutable headers', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::disk('public')->put('gallery/photo.jpg', makePreviewTestRaster('jpeg', 1000, 500));

        $cases = [
            ['stage' => 'tiny', 'expectedW' => 32, 'expectedH' => 16],
            ['stage' => 'low', 'expectedW' => 96, 'expectedH' => 48],
            ['stage' => 'medium', 'expectedW' => 480, 'expectedH' => 240],
        ];

        foreach ($cases as $case) {
            $response = $this->service->serve('gallery/photo.jpg', $case['stage']);
            expect($response->headers->get('Content-Type'))->toBe('image/webp')
                ->and($response->headers->get('Cache-Control'))->toContain('immutable');

            $dims = getimagesize($response->getFile()->getPathname());
            expect($dims[0])->toBe($case['expectedW'])
                ->and($dims[1])->toBe($case['expectedH']);
        }

        expect(Storage::disk('public')->allFiles('image-previews'))->toHaveCount(3);
    });

    it('falls back to low stage for invalid stages, passes through small images, and serves non-raster files', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::disk('public')->put('gallery/wide.jpg', makePreviewTestRaster('jpeg', 400, 200));
        $invalidStage = $this->service->serve('gallery/wide.jpg', '99999');
        expect(getimagesize($invalidStage->getFile()->getPathname())[0])->toBe(96);

        $traversalStage = $this->service->serve('gallery/wide.jpg', '../../etc');
        expect(getimagesize($traversalStage->getFile()->getPathname())[0])->toBe(96);

        Storage::disk('public')->put('gallery/tiny.png', makePreviewTestRaster('png', 24, 12));
        $smallResp = $this->service->serve('gallery/tiny.png', 'tiny');
        expect(getimagesize($smallResp->getFile()->getPathname())[0])->toBe(24);

        Storage::disk('public')->put('icons/mark.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $svgResp = $this->service->serve('icons/mark.svg', 'tiny');
        expect($svgResp->getFile()->getPathname())->toEndWith('mark.svg');
    });

    it('rejects path traversal payloads and missing files with 404', function () {
        expect(fn () => $this->service->serve('../secret.jpg', 'low'))->toThrow(NotFoundHttpException::class);
        expect(fn () => $this->service->serve('%2e%2e/secret.jpg', 'low'))->toThrow(NotFoundHttpException::class);
        expect(fn () => $this->service->serve('a\\b.jpg', 'low'))->toThrow(NotFoundHttpException::class);
        expect(fn () => $this->service->serve("a\0.jpg", 'low'))->toThrow(NotFoundHttpException::class);
        expect(fn () => $this->service->serve('does-not-exist.webp', 'tiny'))->toThrow(NotFoundHttpException::class);
    });

    it('warms previews idempotently according to image width', function () {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::disk('public')->put('warm/wide.jpg', makePreviewTestRaster('jpeg', 800, 400));
        $this->service->warmPreviews('warm/wide.jpg');
        expect(Storage::disk('public')->allFiles('image-previews'))->toHaveCount(2);

        // Calling a second time must not duplicate cached previews.
        $this->service->warmPreviews('warm/wide.jpg');
        expect(Storage::disk('public')->allFiles('image-previews'))->toHaveCount(2);

        // A 200px image only generates the tiny (32px) preview, skipping medium (480px).
        Storage::disk('public')->put('warm/narrow.jpg', makePreviewTestRaster('jpeg', 200, 100));
        $this->service->warmPreviews('warm/narrow.jpg');
        expect(Storage::disk('public')->allFiles('image-previews'))->toHaveCount(3);
    });
});
