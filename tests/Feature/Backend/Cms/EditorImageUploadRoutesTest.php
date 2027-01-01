<?php

use Illuminate\Support\Facades\Storage;
use Tests\Support\RouteTestHelpers;

uses(RouteTestHelpers::class);

/**
 * Valid 1x1 transparent PNG bytes.
 */
function validTinyPngBase64(): string
{
    return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
}

describe('Editor Image Upload Routes', function () {
    it('can upload image for admin', function () {
        Storage::fake('public');

        $user = $this->createAdminUser();
        $this->actingAs($user);

        $response = $this->post('/backend/cms/upload-editor-image', [
            'image' => validTinyPngBase64(),
        ]);

        $response->assertOk();

        // Host-relative URL so saved HTML survives a domain change.
        expect($response->json('url'))->toStartWith('/storage/editor-images/');

        if (extension_loaded('gd') && function_exists('imagewebp')) {
            expect($response->json('url'))->toEndWith('.webp');
        }

        $url = $response->json('url');
        $relativePath = str_replace('/storage/', '', $url);
        Storage::disk('public')->assertExists($relativePath);

        // The URL that upload() returns must be deletable through the delete
        // endpoint — otherwise images are only ever written, never reclaimed.
        $delete = $this->deleteJson('/backend/cms/editor-image', ['urls' => [$url]]);

        $delete->assertOk();
        expect($delete->json('deleted'))->toContain($relativePath);
        expect($delete->json('success'))->toBeTrue();
        Storage::disk('public')->assertMissing($relativePath);
    });

    it('rejects SVG uploads with 422', function () {
        Storage::fake('public');

        $user = $this->createAdminUser();
        $this->actingAs($user);

        $svg = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');

        $response = $this->postJson('/backend/cms/upload-editor-image', [
            'image' => $svg,
        ]);

        $response->assertStatus(422);
    });

    it('rejects spoofed non-image payloads disguised as PNG with 422', function () {
        Storage::fake('public');

        $user = $this->createAdminUser();
        $this->actingAs($user);

        $fakePng = 'data:image/png;base64,'.base64_encode('<?php echo "pwned"; ?>');

        $response = $this->postJson('/backend/cms/upload-editor-image', [
            'image' => $fakePng,
        ]);

        $response->assertStatus(422);
    });

    it('returns 403 for non-admin users', function () {
        $user = $this->createJobSeekerWithProfile();
        $this->actingAs($user);

        $response = $this->post('/backend/cms/upload-editor-image', [
            'image' => validTinyPngBase64(),
        ]);

        $response->assertStatus(403);
    });

    it('refuses to delete files outside the editor images folder', function () {
        Storage::fake('public');

        $user = $this->createAdminUser();
        $this->actingAs($user);

        // Other upload folders and traversal attempts must both be refused.
        $response = $this->deleteJson('/backend/cms/editor-image', [
            'urls' => [
                '/storage/banner/logo.png',
                '/storage/editor-images/../../../storage/framework/.gitignore',
            ],
        ]);

        $response->assertOk();
        expect($response->json('deleted'))->toBeEmpty();
        expect($response->json('success'))->toBeFalse();
        expect($response->json('errors'))->toHaveCount(2);
    });

    it('returns 403 for non-admin users deleting images', function () {
        $user = $this->createJobSeekerWithProfile();
        $this->actingAs($user);

        $response = $this->call('DELETE', '/backend/cms/editor-image', [
            'image_path' => 'test-image.png',
        ]);

        $response->assertStatus(403);
    });
});
