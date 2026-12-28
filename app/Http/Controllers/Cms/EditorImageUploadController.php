<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CmsImageService;
use App\Services\SimpleLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class EditorImageUploadController extends Controller
{
    /**
     * Folder (on the public disk) that receives every editor image.
     */
    protected string $imageDirectory = 'editor-images';

    /**
     * Max image size in bytes (5MB).
     */
    protected int $maxImageSize = CmsImageService::DEFAULT_MAX_BYTES;

    /**
     * Upload a raster image from base64 — validates bytes, optimizes to WebP, rate limited.
     */
    public function upload(Request $request, CmsImageService $imageService): JsonResponse
    {
        $user = $this->getAuthUser();

        if (! $user->hasPermission('cms.dashboard')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $this->checkRateLimit('editor_upload', $user->id, 10, 60);

        try {
            $request->validate([
                'image' => 'required|string',
            ]);

            $stored = $imageService->storeBase64Image(
                (string) $request->input('image'),
                $this->imageDirectory,
                $this->maxImageSize
            );

            RateLimiter::clear($this->getThrottleKey('editor_upload', $user->id));

            SimpleLogger::cms(
                'Editor image uploaded: '.basename($stored['path']),
                [
                    'path' => $stored['path'],
                    'size' => $stored['size'],
                    'original_size' => $stored['original_size'],
                    'mime_type' => $stored['mime_type'],
                    'uploaded_by' => $user->email,
                    'ip' => $request->ip(),
                ]
            );

            return response()->json(['url' => $stored['url']]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->errors()], 422);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Editor image upload failed: '.$e->getMessage(), [
                'user_id' => $user->id,
            ]);

            return response()->json(['error' => 'Upload failed. Please try again.'], 500);
        }
    }

    /**
     * Delete images exclusively from the `editor-images/` directory.
     */
    public function deleteImages(Request $request, CmsImageService $imageService): JsonResponse
    {
        $user = $this->getAuthUser();

        if (! $user->hasPermission('cms.dashboard')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $this->checkRateLimit('editor_delete', $user->id, 20, 60);

        try {
            $request->validate([
                'urls' => 'required|array',
                'urls.*' => 'string',
            ]);

            $deleted = [];
            $errors = [];

            foreach ($request->urls as $url) {
                $relativePath = $imageService->normalizePublicRelativePath((string) $url, true);

                if (
                    $relativePath === null
                    || ! str_starts_with($relativePath, $this->imageDirectory.'/')
                ) {
                    $errors[] = 'Invalid path: '.(string) $url;

                    continue;
                }

                if ($imageService->deletePublicImage($relativePath, [$this->imageDirectory.'/'])) {
                    $deleted[] = $relativePath;
                } elseif (! Storage::disk('public')->exists($relativePath)) {
                    $errors[] = "File not found: {$relativePath}";
                } else {
                    $errors[] = "Failed to delete: {$relativePath}";
                }
            }

            RateLimiter::clear($this->getThrottleKey('editor_delete', $user->id));

            if ($deleted !== []) {
                SimpleLogger::cms(
                    'Editor images deleted',
                    [
                        'deleted_count' => count($deleted),
                        'deleted_paths' => $deleted,
                        'deleted_by' => $user->email,
                        'ip' => $request->ip(),
                    ]
                );
            }

            return response()->json([
                'deleted' => $deleted,
                'errors' => $errors,
                'success' => $errors === [],
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->errors()], 422);
        } catch (\Throwable $e) {
            Log::error('Editor image deletion failed: '.$e->getMessage(), [
                'user_id' => $user->id,
            ]);

            return response()->json(['error' => 'Deletion failed. Please try again.'], 500);
        }
    }

    private function getAuthUser(): User
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(401, 'Unauthenticated');
        }

        return $user;
    }

    private function checkRateLimit(string $action, int $userId, int $maxAttempts = 10, int $decaySeconds = 60): void
    {
        $key = $this->getThrottleKey($action, $userId);
        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            Log::warning("Rate limit exceeded for {$action}", ['user_id' => $userId]);
            throw ValidationException::withMessages([
                'rate_limit' => 'Too many upload attempts. Please wait a moment.',
            ]);
        }
        RateLimiter::hit($key, $decaySeconds);
    }

    private function getThrottleKey(string $action, int $userId): string
    {
        return "editor_{$action}|{$userId}";
    }
}
