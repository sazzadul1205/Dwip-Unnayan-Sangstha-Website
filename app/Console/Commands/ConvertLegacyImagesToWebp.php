<?php

namespace App\Console\Commands;

use App\Services\ImagePreviewService;
use App\Services\SiteIconResolver;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;
use Throwable;

class ConvertLegacyImagesToWebp extends Command
{
    /**
     * @var string
     */
    protected $signature = 'images:convert-webp
        {--dry-run : Preview files and database rows without writing changes}
        {--keep-originals : Keep original non-WebP files after conversion}
        {--db-only : Only update database references where a .webp sibling already exists on disk}
        {--skip-db : Convert files on disk without updating database tables}
        {--warm-previews : Clear stale previews and warm tiny/medium progressive WebP previews for all public WebP images}
        {--limit=0 : Maximum number of images to convert in a single run (0 = unlimited)}';

    /**
     * @var string
     */
    protected $description = 'Convert legacy raster images in storage/app/public to WebP, update DB references, and warm progressive previews.';

    /**
     * @var array<int, string>
     */
    private const SOURCE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'bmp', 'gif'];

    /**
     * @var array<int, string>
     */
    private const PROTECTED_PREFIXES = [
        'image-previews/',
        'cvs/',
        'applicant-cvs/',
        'backups/',
    ];

    /**
     * Browser/iOS icon paths that must retain their original PNG format.
     *
     * @var array<int, string>
     */
    private const PROTECTED_FILES = [
        'images/favicon.png',
        'images/apple-touch-icon.png',
    ];

    /**
     * Verified content tables and columns that can contain public storage image references.
     *
     * @var array<string, array<int, string>>
     */
    private const DB_TARGETS = [
        'about_content' => ['image', 'icon', 'content', 'full_content'],
        'blogs' => ['image', 'full_content'],
        'programs' => ['image', 'full_content_html'],
        'publications' => ['image', 'full_content'],
        'custom_section_data' => ['data'],
        'shared_data' => ['data'],
        'section_configs' => ['custom_props'],
        'applicant_profiles' => ['photo_path'],
        'newsletter_campaigns' => ['content', 'html_content'],
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $keepOriginals = (bool) $this->option('keep-originals');
        $dbOnly = (bool) $this->option('db-only');
        $skipDb = (bool) $this->option('skip-db');
        $warmPreviews = (bool) $this->option('warm-previews');
        $limit = max(0, (int) $this->option('limit'));

        $disk = Storage::disk('public');

        if (! $dbOnly && (! extension_loaded('gd') || ! function_exists('imagewebp'))) {
            $this->error('PHP GD extension with WebP support is required to convert images.');

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('DRY RUN mode enabled — no files, previews, or database rows will be modified.');
        }

        /** @var array<string, string> $convertedMap oldRelativePath => newWebpRelativePath */
        $convertedMap = [];
        $skippedProtected = 0;
        $skippedAnimated = 0;
        $failedFiles = 0;
        $originalBytesTotal = 0;
        $webpBytesTotal = 0;

        $limitReached = false;
        $remainingCandidates = 0;

        if (! $dbOnly) {
            $manager = new ImageManager(new GdDriver);
            $allFiles = $disk->allFiles();
            $candidates = [];

            foreach ($allFiles as $relativePath) {
                $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');

                if ($this->isProtected($normalized)) {
                    $skippedProtected++;

                    continue;
                }

                $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
                if (! in_array($ext, self::SOURCE_EXTENSIONS, true)) {
                    continue;
                }

                $candidates[] = ['path' => $normalized, 'ext' => $ext];
            }

            $totalCandidates = count($candidates);
            if ($totalCandidates > 0) {
                $this->info("Found {$totalCandidates} candidate legacy image(s).");
            }

            $processedCount = 0;

            foreach ($candidates as $index => $candidate) {
                if ($limit > 0 && count($convertedMap) >= $limit) {
                    $limitReached = true;
                    $remainingCandidates = $totalCandidates - $index;
                    $this->warn("Reached --limit={$limit}; {$remainingCandidates} candidate(s) left. Re-run the command to continue.");

                    break;
                }

                $normalized = $candidate['path'];
                $ext = $candidate['ext'];
                $displayIndex = $index + 1;

                try {
                    $bytes = $disk->get($normalized);
                    if (! is_string($bytes) || $bytes === '') {
                        $this->warn("[{$displayIndex}/{$totalCandidates}] Skipping empty/unreadable file: {$normalized}");
                        $failedFiles++;

                        continue;
                    }

                    if ($ext === 'gif' && $this->isAnimatedGif($bytes)) {
                        $this->line("[{$displayIndex}/{$totalCandidates}] Skipping animated GIF: {$normalized}");
                        $skippedAnimated++;

                        continue;
                    }

                    $targetPath = $this->toWebpPath($normalized);
                    $originalSize = strlen($bytes);

                    if ($dryRun) {
                        $convertedMap[$normalized] = $targetPath;
                        $originalBytesTotal += $originalSize;
                        $this->line("[dry-run] [{$displayIndex}/{$totalCandidates}] Would convert: {$normalized} -> {$targetPath}");
                        unset($bytes);

                        continue;
                    }

                    $image = $manager->read($bytes);
                    if ($image->width() > 1920) {
                        $image->scaleDown(width: 1920);
                    }

                    $encoded = (string) $image->toWebp(quality: 85);
                    if ($encoded === '') {
                        $this->warn("[{$displayIndex}/{$totalCandidates}] Failed to encode WebP (empty output), keeping original: {$normalized}");
                        $failedFiles++;
                        unset($bytes, $image, $encoded);

                        continue;
                    }

                    if (! $disk->put($targetPath, $encoded)) {
                        $this->warn("[{$displayIndex}/{$totalCandidates}] Failed to write {$targetPath}, keeping original: {$normalized}");
                        $failedFiles++;
                        unset($bytes, $image, $encoded);

                        continue;
                    }

                    if (! $disk->exists($targetPath)) {
                        $this->warn("[{$displayIndex}/{$totalCandidates}] Missing {$targetPath} after write, keeping original: {$normalized}");
                        $failedFiles++;
                        unset($bytes, $image, $encoded);

                        continue;
                    }

                    $detectedMime = $this->detectMimeType($disk->get($targetPath));
                    if ($detectedMime !== 'image/webp') {
                        $disk->delete($targetPath);
                        $this->warn("[{$displayIndex}/{$totalCandidates}] Encoded file is not valid WebP ({$detectedMime}), keeping original: {$normalized}");
                        $failedFiles++;
                        unset($bytes, $image, $encoded);

                        continue;
                    }

                    $webpSize = strlen($encoded);
                    $originalBytesTotal += $originalSize;
                    $webpBytesTotal += $webpSize;
                    $convertedMap[$normalized] = $targetPath;
                    $processedCount++;

                    $this->line(sprintf(
                        '[%d/%d] Converted %s -> %s (%s -> %s)',
                        $displayIndex,
                        $totalCandidates,
                        $normalized,
                        $targetPath,
                        $this->formatBytes($originalSize),
                        $this->formatBytes($webpSize)
                    ));

                    unset($bytes, $image, $encoded);

                    if ($processedCount % 10 === 0) {
                        gc_collect_cycles();
                    }
                } catch (Throwable $e) {
                    Log::warning('Legacy WebP conversion failed for file: '.$e->getMessage(), [
                        'path' => $normalized,
                    ]);
                    $this->warn("[{$displayIndex}/{$totalCandidates}] Error converting {$normalized}: {$e->getMessage()} (original preserved)");
                    $failedFiles++;
                }
            }
        }

        $dbUpdatedRows = 0;
        $dbUpdatedRefs = 0;
        $dbMissingFiles = [];
        $dbSucceeded = true;

        if (! $skipDb) {
            try {
                $dbStats = $this->updateDatabaseReferences($disk, $convertedMap, $dbOnly, $dryRun);
                $dbUpdatedRows = $dbStats['rows'];
                $dbUpdatedRefs = $dbStats['refs'];
                $dbMissingFiles = $dbStats['missing'];
            } catch (Throwable $e) {
                $dbSucceeded = false;
                Log::error('Failed updating DB image references to WebP: '.$e->getMessage());
                $this->error("Database update failed: {$e->getMessage()} (legacy originals preserved)");
            }
        }

        $deletedOriginals = 0;
        if (! $dryRun && ! $keepOriginals && ! $dbOnly && $dbSucceeded) {
            foreach ($convertedMap as $oldPath => $newPath) {
                if ($oldPath === $newPath || ! $disk->exists($newPath)) {
                    continue;
                }

                if ($disk->exists($oldPath) && $disk->delete($oldPath)) {
                    $deletedOriginals++;
                }
            }
        }

        $stalePreviewsRemoved = 0;
        $previewsWarmed = 0;

        if (! $dryRun && $warmPreviews && ! $dbOnly) {
            $previewService = app(ImagePreviewService::class);

            foreach ($disk->allFiles('image-previews') as $stalePreview) {
                if ($disk->delete($stalePreview)) {
                    $stalePreviewsRemoved++;
                }
            }

            $webpFiles = [];
            foreach ($disk->allFiles() as $file) {
                $normalized = ltrim(str_replace('\\', '/', $file), '/');
                if ($this->isProtected($normalized)) {
                    continue;
                }

                if (strtolower(pathinfo($normalized, PATHINFO_EXTENSION)) !== 'webp') {
                    continue;
                }

                $webpFiles[] = $normalized;
            }

            $totalWebp = count($webpFiles);
            $this->info("Warming progressive previews for {$totalWebp} WebP image(s)...");

            foreach ($webpFiles as $normalized) {
                try {
                    $previewService->warmPreviews($normalized);
                    $previewsWarmed++;

                    if ($previewsWarmed % 20 === 0) {
                        $this->line("  Warmed {$previewsWarmed}/{$totalWebp}...");
                        gc_collect_cycles();
                    }
                } catch (Throwable $e) {
                    Log::warning('Failed warming preview for WebP file: '.$e->getMessage(), [
                        'path' => $normalized,
                    ]);
                }
            }
        }

        if (! $dryRun) {
            try {
                SiteIconResolver::clearCache();
                Cache::store('frontend')->flush();
            } catch (Throwable $e) {
                Log::warning('Cache clear after WebP conversion failed: '.$e->getMessage());
            }
        }

        $this->newLine();
        $this->info('=== Legacy Image WebP Conversion Summary ===');
        if (! $dbOnly) {
            $this->line('Files converted: '.count($convertedMap));
            $this->line("Files skipped (protected): {$skippedProtected}");
            $this->line("Files skipped (animated GIF): {$skippedAnimated}");
            $this->line("Files failed (original preserved): {$failedFiles}");
            if (! $dryRun && $originalBytesTotal > 0) {
                $savedBytes = $originalBytesTotal - $webpBytesTotal;
                $savedPct = round(($savedBytes / $originalBytesTotal) * 100, 1);
                $this->line(sprintf(
                    'Storage size: %s -> %s (saved %s, %.1f%%)',
                    $this->formatBytes($originalBytesTotal),
                    $this->formatBytes($webpBytesTotal),
                    $this->formatBytes($savedBytes),
                    $savedPct
                ));
            }
            $this->line("Legacy originals deleted: {$deletedOriginals}");
            if ($limitReached) {
                $this->warn("Remaining candidate(s) to convert: {$remainingCandidates}");
            }
        }

        if (! $skipDb) {
            $this->line("Database rows updated: {$dbUpdatedRows}");
            $this->line("Database path replacements: {$dbUpdatedRefs}");
            if (! empty($dbMissingFiles)) {
                $uniqueMissing = array_values(array_unique($dbMissingFiles));
                $this->warn('Referenced legacy files missing from disk ('.count($uniqueMissing).'):');
                foreach (array_slice($uniqueMissing, 0, 20) as $missingPath) {
                    $this->line("  - {$missingPath}");
                }
                if (count($uniqueMissing) > 20) {
                    $this->line('  ... and '.(count($uniqueMissing) - 20).' more.');
                }
            }
        }

        if (! $dryRun && $warmPreviews && ! $dbOnly) {
            $this->line("Stale previews removed: {$stalePreviewsRemoved}");
            $this->line("WebP images warmed: {$previewsWarmed}");
        }

        return $dbSucceeded ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<string, string>  $convertedMap
     * @return array{rows: int, refs: int, missing: array<int, string>}
     */
    private function updateDatabaseReferences(
        Filesystem $disk,
        array $convertedMap,
        bool $dbOnly,
        bool $dryRun
    ): array {
        $rowsUpdated = 0;
        $refsUpdated = 0;
        $missing = [];

        // Build lookup for exact replacements from freshly converted files.
        $replacementPairs = $this->buildReplacementPairs($convertedMap);

        foreach (self::DB_TARGETS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $activeColumns = array_values(array_filter(
                $columns,
                fn (string $col) => Schema::hasColumn($table, $col)
            ));

            if (empty($activeColumns)) {
                continue;
            }

            $rows = DB::table($table)
                ->select(array_merge(['id'], $activeColumns))
                ->get();

            foreach ($rows as $row) {
                $updates = [];

                foreach ($activeColumns as $col) {
                    $value = $row->{$col};
                    if (! is_string($value) || $value === '') {
                        continue;
                    }

                    $newValue = $value;
                    $colReplacements = 0;

                    if (! empty($replacementPairs)) {
                        foreach ($replacementPairs as $search => $replace) {
                            if (str_contains($newValue, $search)) {
                                $count = substr_count($newValue, $search);
                                $newValue = str_replace($search, $replace, $newValue);
                                $colReplacements += $count;
                            }
                        }
                    }

                    // Also discover any DB references whose .webp sibling already exists on disk
                    // (covers --db-only mode and previously converted files).
                    $pattern = '~(?P<prefix>/storage/|\\\\/storage\\\\/|profile_photos/|profile_photos\\\\/)(?P<rest>[^"\'<>\s?#)]+?\.(?:jpe?g|png|bmp|gif))~i';
                    $newValue = (string) preg_replace_callback(
                        $pattern,
                        function (array $matches) use ($disk, &$colReplacements, &$missing): string {
                            $rawPrefix = $matches['prefix'];
                            $rawRest = $matches['rest'];
                            $isEscaped = str_contains($rawPrefix, '\\') || str_contains($rawRest, '\\/');

                            $cleanPrefix = str_replace('\\/', '/', $rawPrefix);
                            $cleanRest = str_replace('\\/', '/', $rawRest);

                            $relative = str_starts_with($cleanPrefix, '/storage/')
                                ? ltrim($cleanRest, '/')
                                : 'profile_photos/'.ltrim($cleanRest, '/');
                            $decodedRelative = rawurldecode($relative);

                            if ($this->isProtected($decodedRelative)) {
                                return $matches[0];
                            }

                            $webpRelative = $this->toWebpPath($decodedRelative);
                            if (! $disk->exists($webpRelative)) {
                                if (! $disk->exists($decodedRelative)) {
                                    $missing[] = $decodedRelative;
                                }

                                return $matches[0];
                            }

                            $updatedRest = preg_replace('/\.(?:jpe?g|png|bmp|gif)$/i', '.webp', $rawRest) ?? $rawRest;
                            if ($updatedRest === $rawRest) {
                                return $matches[0];
                            }

                            $colReplacements++;

                            return $rawPrefix.$updatedRest;
                        },
                        $newValue
                    );

                    // Report missing legacy direct paths on single-path columns.
                    if (in_array($col, ['image', 'icon', 'photo_path'], true)
                        && ! str_starts_with($newValue, 'http://')
                        && ! str_starts_with($newValue, 'https://')
                        && ! str_starts_with($newValue, 'data:')
                        && preg_match('/\.(?:jpe?g|png|bmp|gif)$/i', $newValue)) {
                        $trimmed = ltrim(str_replace('/storage/', '', $newValue), '/');
                        if (! $this->isProtected($trimmed) && ! $disk->exists($trimmed)) {
                            $missing[] = $trimmed;
                        }
                    }

                    if ($newValue !== $value && $colReplacements > 0) {
                        $updates[$col] = $newValue;
                        $refsUpdated += $colReplacements;
                    }
                }

                if (! empty($updates)) {
                    $rowsUpdated++;
                    if ($dryRun) {
                        $cols = implode(', ', array_keys($updates));
                        $this->line("[dry-run] Would update {$table}#{$row->id} ({$cols})");
                    } else {
                        DB::table($table)->where('id', $row->id)->update($updates);
                    }
                }
            }
        }

        return [
            'rows' => $rowsUpdated,
            'refs' => $refsUpdated,
            'missing' => $missing,
        ];
    }

    /**
     * Expand converted path map with plain, JSON-escaped, and URL-encoded variants.
     *
     * @param  array<string, string>  $convertedMap
     * @return array<string, string>
     */
    private function buildReplacementPairs(array $convertedMap): array
    {
        $pairs = [];

        foreach ($convertedMap as $oldPath => $newPath) {
            $pairs[$oldPath] = $newPath;
            $pairs[str_replace('/', '\\/', $oldPath)] = str_replace('/', '\\/', $newPath);

            $encodedOld = implode('/', array_map('rawurlencode', explode('/', $oldPath)));
            $encodedNew = implode('/', array_map('rawurlencode', explode('/', $newPath)));
            if ($encodedOld !== $oldPath) {
                $pairs[$encodedOld] = $encodedNew;
                $pairs[str_replace('/', '\\/', $encodedOld)] = str_replace('/', '\\/', $encodedNew);
            }
        }

        // Replace longer paths first to avoid partial substring collisions.
        uksort($pairs, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return $pairs;
    }

    private function isProtected(string $normalizedPath): bool
    {
        $lower = strtolower($normalizedPath);

        if (in_array($lower, self::PROTECTED_FILES, true)) {
            return true;
        }

        foreach (self::PROTECTED_PREFIXES as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function toWebpPath(string $relativePath): string
    {
        return preg_replace('/\.[^.\/]+$/', '.webp', $relativePath) ?? ($relativePath.'.webp');
    }

    private function isAnimatedGif(string $bytes): bool
    {
        $matches = preg_match_all('#\x00\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $bytes);

        return is_int($matches) && $matches > 1;
    }

    private function detectMimeType(?string $bytes): ?string
    {
        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = @finfo_buffer($finfo, $bytes);
                if (is_string($mime) && $mime !== '') {
                    return strtolower(trim($mime));
                }
            }
        }

        $info = @getimagesizefromstring($bytes);
        if (is_array($info) && isset($info['mime']) && is_string($info['mime'])) {
            return strtolower(trim($info['mime']));
        }

        return null;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / 1048576, 2).' MB';
    }
}
