<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Generates and caches allowlisted progressive WebP preview stages for stored public raster images.
 */
class ImagePreviewService
{
    /**
     * Strict allowlist of progressive preview stages to prevent arbitrary-width cache bombing.
     *
     * @var array<string, array{width: int, quality: int}>
     */
    private const STAGES = [
        'tiny' => ['width' => 32, 'quality' => 20],
        'low' => ['width' => 96, 'quality' => 35],
        'medium' => ['width' => 480, 'quality' => 55],
    ];

    /**
     * Serve a cached WebP preview for the requested stage, falling back to the original file.
     */
    public function serve(string $path, ?string $stage = null): BinaryFileResponse
    {
        if ($this->hasTraversal($path)) {
            abort(404);
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            abort(404);
        }

        $stageKey = is_string($stage) && array_key_exists(strtolower($stage), self::STAGES)
            ? strtolower($stage)
            : 'low';
        $targetWidth = self::STAGES[$stageKey]['width'];
        $quality = self::STAGES[$stageKey]['quality'];

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true)
            && extension_loaded('gd')
            && function_exists('imagewebp')) {
            $sourcePath = $disk->path($path);
            $imageSize = @getimagesize($sourcePath);

            if ($imageSize && $imageSize[0] > $targetWidth) {
                $previewPath = 'image-previews/'.hash(
                    'sha256',
                    $path.'|'.filemtime($sourcePath).'|'.$targetWidth.'|'.$quality
                ).'.webp';

                if (! $disk->exists($previewPath)) {
                    $this->generatePreview($disk, $path, $previewPath, $targetWidth, $quality);
                }

                if ($disk->exists($previewPath)) {
                    return response()->file($disk->path($previewPath), [
                        'Content-Type' => 'image/webp',
                        'Cache-Control' => 'public, max-age=31536000, immutable',
                    ]);
                }
            }
        }

        return response()->file($disk->path($path));
    }

    private function hasTraversal(string $path): bool
    {
        $decoded = rawurldecode($path);

        foreach ([$path, $decoded] as $candidate) {
            if (str_contains($candidate, '..') || str_contains($candidate, '\\') || str_contains($candidate, "\0")) {
                return true;
            }
        }

        return false;
    }

    private function generatePreview(
        Filesystem $disk,
        string $sourcePath,
        string $previewPath,
        int $targetWidth,
        int $quality
    ): void {
        $bytes = $disk->get($sourcePath);
        if (! is_string($bytes) || $bytes === '') {
            return;
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return;
        }

        $preview = imagescale($source, $targetWidth);
        unset($source);

        if ($preview === false) {
            return;
        }

        imagealphablending($preview, false);
        imagesavealpha($preview, true);

        ob_start();
        $encoded = imagewebp($preview, null, $quality);
        $previewContent = ob_get_clean();
        unset($preview);

        if ($encoded && is_string($previewContent) && $previewContent !== '') {
            $disk->put($previewPath, $previewContent);
        }
    }
}
