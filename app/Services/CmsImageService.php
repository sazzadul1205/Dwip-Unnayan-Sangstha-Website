<?php

namespace App\Services;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;
use InvalidArgumentException;
use RuntimeException;

/**
 * Centralized, secure handler for base64 CMS image uploads, optimization, and deletion.
 *
 * Security invariants:
 * - Validates decoded binary bytes via finfo (ignores spoofed data-URI MIME labels).
 * - Strict raster allowlist only (rejects SVG, HTML, PHP, and arbitrary binaries).
 * - Uses Intervention/Image v3 API (toWebp) and ensures saved extension matches bytes.
 * - Rejects path traversal and refuses to delete files outside allowed CMS prefixes.
 */
class CmsImageService
{
    public const DEFAULT_MAX_BYTES = 5 * 1024 * 1024;

    /**
     * Strict raster MIME -> canonical extension allowlist (SVG intentionally excluded).
     *
     * @var array<string, string>
     */
    private const ALLOWED_MIME_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/bmp' => 'bmp',
        'image/x-ms-bmp' => 'bmp',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ];

    /**
     * Protected storage folders that CMS cleanup must never touch.
     *
     * @var array<int, string>
     */
    private const PROTECTED_PREFIXES = [
        'cvs/',
        'applicant-cvs/',
        'profile_photos/',
        'applicant-photos/',
        'backups/',
    ];

    /**
     * Validate, optionally optimize, and store a base64-encoded raster image on the public disk.
     *
     * @return array{path: string, url: string, size: int, original_size: int, mime_type: string, extension: string}
     *
     * @throws InvalidArgumentException When the payload is malformed, oversized, or not an allowed raster image.
     * @throws RuntimeException When the file cannot be written to disk.
     */
    public function storeBase64Image(
        string $base64,
        string $directory,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        bool $optimize = true
    ): array {
        if (! str_starts_with($base64, 'data:image/')) {
            throw new InvalidArgumentException('Invalid image format.');
        }

        if (! preg_match('/^data:([^;]+);base64,/', $base64, $matches)) {
            throw new InvalidArgumentException('Invalid base64 image header.');
        }

        $declaredMime = strtolower(trim($matches[1]));
        if (! array_key_exists($declaredMime, self::ALLOWED_MIME_MAP)) {
            throw new InvalidArgumentException('Unsupported image type: '.$declaredMime);
        }

        $parts = explode(',', $base64, 2);
        if (count($parts) < 2) {
            throw new InvalidArgumentException('Invalid base64 image payload.');
        }

        $decoded = base64_decode($parts[1], true);
        if ($decoded === false || $decoded === '') {
            throw new InvalidArgumentException('Failed to decode base64 image data.');
        }

        return $this->storeDecodedImage($decoded, $directory, $maxBytes, $optimize);
    }

    /**
     * Validate, convert to WebP, and store a multipart uploaded raster image on the public disk.
     *
     * @return array{path: string, url: string, size: int, original_size: int, mime_type: string, extension: string}
     *
     * @throws InvalidArgumentException When the payload is malformed, oversized, or not an allowed raster image.
     * @throws RuntimeException When the file cannot be written to disk.
     */
    public function storeUploadedImage(
        UploadedFile $file,
        string $directory,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        bool $optimize = true,
        ?string $customBasename = null
    ): array {
        $bytes = $file->get();
        if (! is_string($bytes) || $bytes === '') {
            throw new InvalidArgumentException('Uploaded image file is empty or unreadable.');
        }

        return $this->storeDecodedImage($bytes, $directory, $maxBytes, $optimize, $customBasename);
    }

    /**
     * Shared storage pipeline for decoded base64 and UploadedFile raster image bytes.
     *
     * @return array{path: string, url: string, size: int, original_size: int, mime_type: string, extension: string}
     */
    private function storeDecodedImage(
        string $decoded,
        string $directory,
        int $maxBytes,
        bool $optimize,
        ?string $customBasename = null
    ): array {
        $originalSize = strlen($decoded);
        if ($originalSize === 0) {
            throw new InvalidArgumentException('Image payload is empty.');
        }

        if ($originalSize > $maxBytes) {
            $maxMb = round($maxBytes / 1024 / 1024, 1);
            throw new InvalidArgumentException("Image too large. Maximum size is {$maxMb}MB.");
        }

        $detectedMime = $this->detectMimeType($decoded);
        if ($detectedMime === null || ! array_key_exists($detectedMime, self::ALLOWED_MIME_MAP)) {
            throw new InvalidArgumentException('File content is not a supported raster image.');
        }

        $extension = self::ALLOWED_MIME_MAP[$detectedMime];
        $content = $decoded;
        $outputMime = $detectedMime;

        if ($optimize) {
            [$content, $outputMime, $extension] = $this->optimize($decoded, $detectedMime, $extension);
        }

        $safeDirectory = $this->sanitizeDirectory($directory);
        $disk = Storage::disk('public');

        if (! $this->ensureDirectoryExists($disk, $safeDirectory)) {
            throw new RuntimeException('The server image folder is not writable.');
        }

        $safeBasename = $customBasename !== null
            ? trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', $customBasename) ?? '', '-')
            : '';
        $filename = $safeBasename !== ''
            ? $safeBasename.'.'.$extension
            : date('Ymd').'_'.Str::uuid().'.'.$extension;
        $path = $safeDirectory.'/'.$filename;

        if (! $disk->put($path, $content)) {
            throw new RuntimeException('Failed to save image to public storage.');
        }

        if (! $disk->exists($path)) {
            throw new RuntimeException('The uploaded image is missing after write.');
        }

        try {
            app(ImagePreviewService::class)->warmPreviews($path);
        } catch (\Throwable $e) {
            Log::warning('Failed to warm progressive image previews: '.$e->getMessage(), ['path' => $path]);
        }

        return [
            'path' => $path,
            'url' => '/storage/'.$path,
            'size' => strlen($content),
            'original_size' => $originalSize,
            'mime_type' => $outputMime,
            'extension' => $extension,
        ];
    }

    /**
     * Safely delete an image on the public disk.
     *
     * @param  array<int, string>|null  $allowedPrefixes  Optional allowlist of directory prefixes (e.g. ['editor-images/']).
     */
    public function deletePublicImage(string $pathOrUrl, ?array $allowedPrefixes = null): bool
    {
        $relativePath = $this->normalizePublicRelativePath($pathOrUrl, $allowedPrefixes !== null);
        if ($relativePath === null) {
            return false;
        }

        foreach (self::PROTECTED_PREFIXES as $protected) {
            if (str_starts_with($relativePath, $protected)) {
                return false;
            }
        }

        if ($allowedPrefixes !== null) {
            $allowed = false;
            foreach ($allowedPrefixes as $prefix) {
                $normalizedPrefix = ltrim(str_replace('\\', '/', $prefix), '/');
                if ($normalizedPrefix !== '' && str_starts_with($relativePath, $normalizedPrefix)) {
                    $allowed = true;
                    break;
                }
            }
            if (! $allowed) {
                return false;
            }
        }

        try {
            $disk = Storage::disk('public');
            if ($disk->exists($relativePath)) {
                return $disk->delete($relativePath);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to delete CMS image: '.$e->getMessage(), ['path' => $relativePath]);
        }

        return false;
    }

    /**
     * Normalize a stored URL or relative path into a safe public-disk relative path.
     */
    public function normalizePublicRelativePath(string $pathOrUrl, bool $allowBareRelative = false): ?string
    {
        $trimmed = trim($pathOrUrl);
        if ($trimmed === '' || str_starts_with($trimmed, 'data:') || str_contains($trimmed, "\0") || str_contains($trimmed, '\\')) {
            return null;
        }

        $parsedPath = parse_url($trimmed, PHP_URL_PATH);
        if (! is_string($parsedPath) || $parsedPath === '') {
            return null;
        }

        $isExternalUrl = preg_match('#^https?://#i', $trimmed) === 1;
        if ($isExternalUrl && ! str_starts_with($parsedPath, '/storage/')) {
            return null;
        }

        if (str_starts_with($parsedPath, '/storage/')) {
            $relative = ltrim(substr($parsedPath, strlen('/storage/')), '/');
        } elseif ($allowBareRelative && ! str_starts_with($parsedPath, '/')) {
            $relative = $parsedPath;
        } elseif ($allowBareRelative && str_starts_with($parsedPath, '/')) {
            $relative = ltrim($parsedPath, '/');
        } else {
            return null;
        }

        if ($relative === '' || str_contains($relative, '..') || str_starts_with($relative, '.')) {
            return null;
        }

        // Guard against URL-encoded traversal attempts (%2e%2e).
        $decoded = rawurldecode($relative);
        if (str_contains($decoded, '..') || str_contains($decoded, '\\') || str_contains($decoded, "\0")) {
            return null;
        }

        return $relative;
    }

    /**
     * Check whether a string looks like a host-relative public storage image path.
     */
    public static function isStoragePath(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, '/storage/') && ! str_starts_with($value, 'data:');
    }

    /**
     * Check whether a string is a base64 data URI image.
     */
    public static function isBase64Image(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, 'data:image/');
    }

    /**
     * Detect actual MIME type from binary image bytes.
     */
    private function detectMimeType(string $bytes): ?string
    {
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = @finfo_buffer($finfo, $bytes);
                if (is_string($mime) && $mime !== '') {
                    return strtolower(trim($mime));
                }
            }
        }

        if (function_exists('getimagesizefromstring')) {
            $info = @getimagesizefromstring($bytes);
            if (is_array($info) && isset($info['mime']) && is_string($info['mime'])) {
                return strtolower(trim($info['mime']));
            }
        }

        return null;
    }

    /**
     * Encode supported raster image bytes to WebP, resizing down to `$maxWidth`.
     * Uses Intervention/Image v3 when available and falls back seamlessly to pure PHP GD
     * so shared-hosting deployments without `intervention/image` in vendor/ still convert to WebP.
     */
    public function encodeToWebp(string $bytes, int $maxWidth = 1920, int $quality = 85): ?string
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            return null;
        }

        if (class_exists(ImageManager::class) && class_exists(GdDriver::class)) {
            try {
                $manager = new ImageManager(new GdDriver);
                $image = $manager->read($bytes);

                if ($maxWidth > 0 && $image->width() > $maxWidth) {
                    $image->scaleDown(width: $maxWidth);
                }

                $encoded = (string) $image->toWebp(quality: $quality);
                if ($encoded !== '') {
                    return $encoded;
                }
            } catch (\Throwable $e) {
                Log::warning('Intervention WebP encode failed, falling back to pure GD: '.$e->getMessage());
            }
        }

        return $this->encodeWebpWithGd($bytes, $maxWidth, $quality);
    }

    /**
     * Pure PHP GD WebP encoder with palette-to-truecolor conversion and alpha preservation.
     */
    private function encodeWebpWithGd(string $bytes, int $maxWidth = 1920, int $quality = 85): ?string
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $gd = @imagecreatefromstring($bytes);
        if ($gd === false) {
            return null;
        }

        if (! imageistruecolor($gd) && function_exists('imagepalettetotruecolor')) {
            imagepalettetotruecolor($gd);
        }

        if ($maxWidth > 0 && imagesx($gd) > $maxWidth) {
            $scaled = imagescale($gd, $maxWidth);
            unset($gd);

            if ($scaled === false) {
                return null;
            }

            $gd = $scaled;
        }

        imagealphablending($gd, false);
        imagesavealpha($gd, true);

        ob_start();
        $ok = imagewebp($gd, null, $quality);
        $encoded = ob_get_clean();
        unset($gd);

        if ($ok && is_string($encoded) && $encoded !== '') {
            return $encoded;
        }

        return null;
    }

    /**
     * Optimize and convert supported raster images to WebP (Intervention/Image v3 with pure GD fallback).
     * Preserves `.ico` favicons and animated GIFs, and always keeps the filename extension in sync with encoded bytes.
     *
     * @return array{0: string, 1: string, 2: string} [bytes, mime, extension]
     */
    private function optimize(string $bytes, string $mimeType, string $extension): array
    {
        if ($extension === 'ico') {
            return [$bytes, $mimeType, $extension];
        }

        if ($extension === 'gif' && $this->isAnimatedGif($bytes)) {
            return [$bytes, $mimeType, $extension];
        }

        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            return [$bytes, $mimeType, $extension];
        }

        try {
            if ($extension === 'webp') {
                $info = @getimagesizefromstring($bytes);
                if (is_array($info) && ($info[0] ?? 0) <= 1920) {
                    return [$bytes, 'image/webp', 'webp'];
                }
            }

            $encoded = $this->encodeToWebp($bytes, 1920, 85);
            if ($encoded !== null && $encoded !== '') {
                return [$encoded, 'image/webp', 'webp'];
            }

            return [$bytes, $mimeType, $extension];
        } catch (\Throwable $e) {
            Log::warning('Image optimization failed, using original: '.$e->getMessage());

            return [$bytes, $mimeType, $extension];
        }
    }

    /**
     * Detect multi-frame animated GIFs by counting graphic control extension blocks.
     */
    private function isAnimatedGif(string $bytes): bool
    {
        $matches = preg_match_all('#\x00\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $bytes);

        return is_int($matches) && $matches > 1;
    }

    /**
     * Sanitize target subdirectory on the public disk.
     */
    private function sanitizeDirectory(string $directory): string
    {
        $normalized = strtolower(trim(str_replace('\\', '/', $directory), '/'));
        $segments = array_filter(explode('/', $normalized), fn (string $s) => $s !== '' && $s !== '.' && $s !== '..');
        $cleanSegments = array_map(
            fn (string $segment) => trim(preg_replace('/[^a-z0-9_-]+/', '-', $segment) ?? '', '-'),
            $segments
        );
        $cleanSegments = array_filter($cleanSegments, fn (string $s) => $s !== '');

        return $cleanSegments === [] ? 'uploads/cms' : implode('/', $cleanSegments);
    }

    private function ensureDirectoryExists(\Illuminate\Contracts\Filesystem\Filesystem $disk, string $directory): bool
    {
        if ($disk->exists($directory)) {
            return true;
        }

        try {
            if (method_exists($disk, 'path')) {
                (new Filesystem)->makeDirectory($disk->path($directory), 0755, true, true);
            } else {
                $disk->makeDirectory($directory);
            }
        } catch (\Throwable $e) {
            Log::warning('Could not create CMS image directory: '.$e->getMessage(), ['directory' => $directory]);
            $disk->makeDirectory($directory);
        }

        return $disk->exists($directory) || $disk->makeDirectory($directory);
    }
}
