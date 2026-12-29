<?php

// ============================================
// PUBLIC FRONTEND ROUTES
// URL: /* (catch-all for public pages)
// ============================================

// Controllers
use App\Http\Controllers\Frontend\PageController;
// Services
use App\Services\ImagePreviewService;
// Http & Facades
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
// Inertia
use Inertia\Inertia;

// Excluded paths for dynamic routes
$excludedPaths = ['admin', 'backend', 'login', 'register', 'dashboard', 'api', 'storage', 'image-preview', 'playground', '_warmup', 'auth', 'complete-profile', 'seeker', 'test-write'];
$exclusionPattern = '^(?!'.implode('|', $excludedPaths).').*$';

// Progressive image preview serving
Route::get('/image-preview/{path}', function (Request $request, string $path) {
    $stage = $request->query('stage');

    return app(ImagePreviewService::class)->serve($path, is_string($stage) ? $stage : null);
})->where('path', '.*')->name('image.preview');

// Unauthorized access page
Route::get('/unauthorized', function () {
    return Inertia::render('UnauthorizedAccess', [
        'status' => 403,
        'message' => session('error', 'You do not have permission to access this page.'),
    ]);
})->name('unauthorized.access');

// Home page
Route::get('/', [PageController::class, 'show'])->name('home');

// Sitemap page
Route::get('/sitemap', [PageController::class, 'sitemap'])->name('sitemap');

// Dynamic detail pages (more specific pattern)
Route::get('/{pageSlug}/{detailSlug}', [PageController::class, 'show'])
    ->where('pageSlug', $exclusionPattern)
    ->where('detailSlug', '.*');

// Dynamic listing pages (catch-all)
Route::get('/{pageSlug}', [PageController::class, 'show'])
    ->where('pageSlug', $exclusionPattern);
