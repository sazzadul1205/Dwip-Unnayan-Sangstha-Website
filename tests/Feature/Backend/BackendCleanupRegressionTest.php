<?php

use App\Http\Middleware\StaticAssetCache;
use App\Models\pages\Blog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(Tests\Support\RouteTestHelpers::class);

describe('BlogController::forceDelete', function () {
    it('permanently deletes a blog along with its local banner and embedded editor images', function () {
        Storage::fake('public');
        Cache::store('frontend')->put('blogs_all', ['stale']);

        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        Storage::disk('public')->put('Blogs/hero.png', 'hero-bytes');
        Storage::disk('public')->put('editor-images/inline.png', 'inline-bytes');
        Storage::disk('public')->put('editor-images/keep.png', 'keep-bytes');

        $blog = Blog::factory()->create([
            'image' => '/storage/Blogs/hero.png',
            'full_content' => '<p>Body</p><img src="/storage/editor-images/inline.png" alt="inline">',
        ]);
        $blog->delete();

        $response = $this->delete("/backend/cms/blogs/force-delete/{$blog->id}");
        $response->assertStatus(302)->assertSessionHas('success');

        expect(Blog::withTrashed()->find($blog->id))->toBeNull()
            ->and(Storage::disk('public')->exists('Blogs/hero.png'))->toBeFalse()
            ->and(Storage::disk('public')->exists('editor-images/inline.png'))->toBeFalse()
            ->and(Storage::disk('public')->exists('editor-images/keep.png'))->toBeTrue()
            ->and(Cache::store('frontend')->has('blogs_all'))->toBeFalse();
    });
});

describe('Auth redirect routes', function () {
    it('redirects to backend.dashboard after password confirmation without RouteNotFoundException', function () {
        $user = $this->createAdminUser();
        $user->update(['password' => Hash::make('SecretPass123!')]);
        $this->actingAs($user);

        $response = $this->post('/confirm-password', [
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect('/dashboard');
    });

    it('redirects already-verified users to backend.dashboard when requesting verification resend', function () {
        $user = $this->createAdminUser();
        $this->actingAs($user);

        $response = $this->post('/email/verification-notification');

        $response->assertRedirect('/dashboard');
    });
});

describe('StaticAssetCache middleware', function () {
    it('handles JsonResponse and RedirectResponse without TypeError and sets cache headers for static assets', function () {
        $middleware = new StaticAssetCache;

        $jsonRes = $middleware->handle(
            Request::create('/api/jobs', 'GET'),
            fn () => response()->json(['ok' => true])
        );
        expect($jsonRes->getStatusCode())->toBe(200)
            ->and($jsonRes->headers->get('X-Content-Type-Options'))->toBe('nosniff');

        $redirectRes = $middleware->handle(
            Request::create('/old', 'GET'),
            fn () => redirect('/new')
        );
        expect($redirectRes->getStatusCode())->toBe(302);

        $staticRes = $middleware->handle(
            Request::create('/assets/app.js', 'GET'),
            fn () => response('console.log(1);', 200, ['Content-Type' => 'application/javascript'])
        );
        expect($staticRes->headers->get('Cache-Control'))->toContain('immutable')
            ->and($staticRes->headers->has('ETag'))->toBeTrue();
    });
});

describe('RoleController privilege level enforcement and primary role display', function () {
    it('allows an admin (level 90) to create roles below 90 and rejects levels >= 90', function () {
        $adminRole = Role::create([
            'name' => 'Admin',
            'slug' => 'admin',
            'level' => 90,
            'is_active' => true,
        ]);
        $storePerm = Permission::create([
            'name' => 'Store Roles',
            'slug' => 'roles.store',
            'module' => 'roles',
            'action' => 'store',
            'is_active' => true,
        ]);
        $showPerm = Permission::create([
            'name' => 'Show Roles',
            'slug' => 'roles.show',
            'module' => 'roles',
            'action' => 'show',
            'is_active' => true,
        ]);
        $adminRole->permissions()->attach([$storePerm->id => ['granted' => true], $showPerm->id => ['granted' => true]]);

        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->roles()->attach($adminRole->id, ['is_active' => true]);
        $this->actingAs($admin);

        // Allowed: level 50 < 90
        $ok = $this->post('/backend/roles', [
            'name' => 'Coordinator',
            'slug' => 'coordinator',
            'level' => 50,
            'is_active' => true,
        ]);
        $ok->assertStatus(302)->assertSessionHasNoErrors();
        expect(Role::where('slug', 'coordinator')->exists())->toBeTrue();

        // Denied: level 90 >= 90
        $sameLevel = $this->post('/backend/roles', [
            'name' => 'Peer Admin',
            'slug' => 'peer-admin',
            'level' => 90,
            'is_active' => true,
        ]);
        $sameLevel->assertSessionHasErrors('level');
        expect(Role::where('slug', 'peer-admin')->exists())->toBeFalse();

        // Denied: level 95 >= 90
        $higherLevel = $this->post('/backend/roles', [
            'name' => 'Super Peer',
            'slug' => 'super-peer',
            'level' => 95,
            'is_active' => true,
        ]);
        $higherLevel->assertSessionHasErrors('level');
        expect(Role::where('slug', 'super-peer')->exists())->toBeFalse();

        // Show route exposes primary role name string (not null)
        $this->get("/backend/roles/{$adminRole->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('Backend/Roles/Show')
                ->where('users.0.role', 'Admin'));
    });
});

describe('HasRoles cache tracking and invalidation', function () {
    it('tracks and invalidates hasRole and hasPermission caches on removeRole', function () {
        Cache::flush();

        $role = Role::create([
            'name' => 'Reviewer',
            'slug' => 'reviewer-cache',
            'level' => 30,
            'is_active' => true,
        ]);
        $perm = Permission::create([
            'name' => 'View Apps',
            'slug' => 'apps.view.cache',
            'module' => 'applications',
            'action' => 'view',
            'is_active' => true,
        ]);
        $role->permissions()->attach($perm->id, ['granted' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->roles()->attach($role->id, ['is_active' => true]);

        expect($user->hasRole('reviewer-cache'))->toBeTrue()
            ->and($user->hasPermission('apps.view.cache'))->toBeTrue();

        $user->removeRole('reviewer-cache');

        expect($user->hasRole('reviewer-cache'))->toBeFalse()
            ->and($user->hasPermission('apps.view.cache'))->toBeFalse();
    });
});

describe('Inertia page path configuration', function () {
    it('points both runtime and testing page_paths to lowercase resources/js/pages for Linux CI', function () {
        expect(config('inertia.page_paths'))->toBe([resource_path('js/pages')])
            ->and(config('inertia.testing.page_paths'))->toBe([resource_path('js/pages')]);
    });
});
