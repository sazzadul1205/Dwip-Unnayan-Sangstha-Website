<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\pages\Page;
use Illuminate\Support\Facades\Cache;

uses(Tests\Support\RouteTestHelpers::class);

/**
 * Helper to create a verified user with NO permissions or roles.
 */
function createUnprivilegedVerifiedUser(): User
{
    return User::factory()->create([
        'email_verified_at' => now(),
    ]);
}

describe('RBAC authorization matrix', function () {
    it('redirects guests away from all protected admin routes', function () {
        $routes = [
            '/backend/users',
            '/backend/roles',
            '/backend/backup',
            '/backend/backup/status',
            '/backend/logs',
            '/backend/audit-logs',
            '/backend/cms/pages',
            '/backend/cms/shared',
            '/backend/applications',
            '/backend/email-templates',
            '/backend/assets',
            '/backend/page-map',
            '/backend/cache/status',
        ];

        foreach ($routes as $uri) {
            $response = $this->get($uri);
            expect($response->status())->toBeIn([302, 401], "Guest should not access {$uri}");
            if ($response->status() === 302) {
                expect($response->headers->get('Location'))->toContain('/login');
            }
        }
    });

    it('blocks job seekers and unprivileged users from admin GET and JSON endpoints', function () {
        $seeker = $this->createJobSeekerWithProfile();
        $bare = createUnprivilegedVerifiedUser();

        $htmlRoutes = [
            '/backend/users',
            '/backend/roles',
            '/backend/backup',
            '/backend/logs',
            '/backend/audit-logs',
            '/backend/cms/pages',
            '/backend/cms/shared',
            '/backend/applications',
            '/backend/email-templates',
            '/backend/assets',
            '/backend/page-map',
        ];

        $jsonRoutes = [
            '/backend/backup/status',
            '/backend/cache/status',
        ];

        foreach ([$seeker, $bare] as $user) {
            $this->actingAs($user);

            foreach ($htmlRoutes as $uri) {
                $response = $this->get($uri);
                expect($response->status())->toBeIn([302, 403], "User {$user->id} should be denied {$uri}, got {$response->status()}");
            }

            foreach ($jsonRoutes as $uri) {
                $response = $this->getJson($uri);
                expect($response->status())->toBeIn([302, 403], "User {$user->id} should be denied JSON {$uri}, got {$response->status()}");
            }
        }
    });

    it('prevents unprivileged users from mutating users, CMS pages, or backups', function () {
        $seeker = $this->createJobSeekerWithProfile();
        $this->actingAs($seeker);

        $usersBefore = User::count();
        $this->post('/backend/users', [
            'name' => 'Escalated Admin',
            'email' => 'evil@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);
        expect(User::count())->toBe($usersBefore);

        $pagesBefore = Page::count();
        $this->post('/backend/cms/pages/store', [
            'slug' => 'hacked-page',
            'name' => 'Hacked Page',
        ]);
        expect(Page::count())->toBe($pagesBefore);

        $backupRes = $this->postJson('/backend/backup/create-manual', ['type' => 'database']);
        expect($backupRes->status())->toBeIn([302, 403]);
    });
});

describe('HasRoles permission caching', function () {
    it('caches permissions under user_permissions_{id} and refreshes after cache clear', function () {
        Cache::flush();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $role = Role::create([
            'name' => 'Editor',
            'slug' => 'editor-cache-test',
            'level' => 40,
            'is_active' => true,
        ]);
        $perm = Permission::create([
            'name' => 'View Pages',
            'slug' => 'pages.view',
            'module' => 'cms',
            'action' => 'view',
            'is_active' => true,
        ]);

        $role->permissions()->attach($perm->id, ['granted' => true]);
        $user->roles()->attach($role->id, ['is_active' => true]);

        $fresh = $user->fresh();
        expect($fresh->permissions)->toContain('pages.view')
            ->and(Cache::has("user_permissions_{$fresh->id}"))->toBeTrue();

        // Remove permission from role — cached copy still contains it until invalidated
        $role->permissions()->detach($perm->id);
        expect($fresh->permissions)->toContain('pages.view');

        // Clearing cache forces reload from database
        Cache::forget("user_permissions_{$fresh->id}");
        $reloaded = $user->fresh();
        expect($reloaded->permissions)->not->toContain('pages.view');
    });
});
