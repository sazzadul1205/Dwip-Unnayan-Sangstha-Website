<?php

use App\Models\pages\CustomSectionData;
use App\Models\pages\Page;
use App\Models\pages\SectionConfig;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

uses(Tests\Support\RouteTestHelpers::class);

beforeEach(function () {
    Cache::flush();
    Cache::store('frontend')->flush();
    $this->withoutVite();
});

describe('End-to-end CMS Page Builder lifecycle', function () {
    it('creates a page with default banner, adds and reorders sections, invalidates cache, toggles inactive, soft-deletes, restores, and force-deletes', function () {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        // 1. Create page — should auto-create default PageBannerSection
        $createRes = $this->post('/backend/cms/pages/store', [
            'slug' => 'coastal-initiative',
            'name' => 'Coastal Initiative',
            'title' => 'Coastal Initiative | DUS',
            'description' => 'Protecting island communities',
            'is_active' => true,
        ]);
        $createRes->assertStatus(302)->assertSessionHasNoErrors();

        $page = Page::where('slug', 'coastal-initiative')->firstOrFail();
        $banner = SectionConfig::where('page_slug', $page->slug)
            ->where('component', 'PageBannerSection')
            ->firstOrFail();

        // 2. Public route renders HTTP 200 with page loaded
        $this->get('/coastal-initiative')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('Frontend/GenericPage')
                ->where('notFound', false)
                ->where('pageSlug', 'coastal-initiative'));

        // 3. Add TextContentSection & HtmlCssSection
        $this->post('/backend/cms/sections', [
            'page_id' => $page->id,
            'component' => 'TextContentSection',
            'section_key' => 'overview-text',
            'data_table' => 'custom_section_data',
            'is_enabled' => true,
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $this->post('/backend/cms/sections', [
            'page_id' => $page->id,
            'component' => 'HtmlCssSection',
            'section_key' => 'custom-callout',
            'data_table' => 'custom_section_data',
            'is_enabled' => true,
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $textSection = SectionConfig::where('page_slug', $page->slug)->where('section_key', 'overview-text')->firstOrFail();
        $htmlSection = SectionConfig::where('page_slug', $page->slug)->where('section_key', 'custom-callout')->firstOrFail();

        expect(CustomSectionData::where('page_slug', $page->slug)->where('section_key', 'overview-text')->exists())->toBeTrue()
            ->and(CustomSectionData::where('page_slug', $page->slug)->where('section_key', 'custom-callout')->exists())->toBeTrue();

        // 4. Update section data & reorder — frontend cache must reflect new content and order
        $this->put("/backend/cms/sections/update/{$textSection->id}", [
            'section_key' => 'overview-text',
            'is_enabled' => true,
            'data' => [
                'heading' => 'Updated Coastal Heading',
            ],
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $orderRes = $this->postJson("/backend/cms/sections/{$page->id}/update-order", [
            'orders' => [
                ['id' => $banner->id, 'display_order' => 1],
                ['id' => $htmlSection->id, 'display_order' => 2],
                ['id' => $textSection->id, 'display_order' => 3],
            ],
        ]);
        $orderRes->assertOk()->assertJson(['success' => true]);

        expect($htmlSection->fresh()->display_order)->toBe(2)
            ->and($textSection->fresh()->display_order)->toBe(3);

        $this->get('/coastal-initiative')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('notFound', false)
                ->has('sectionConfig', 3));

        // 5. Toggle inactive — public page renders NotFound
        $this->post("/backend/cms/pages/toggle-status/{$page->id}")
            ->assertStatus(302)->assertSessionHasNoErrors();

        expect((bool) $page->fresh()->is_active)->toBeFalse();
        $this->get('/coastal-initiative')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('Frontend/NotFound')
                ->where('notFound', true));

        // 6. Soft delete, restore, and force delete
        $this->delete("/backend/cms/pages/destroy/{$page->id}")->assertStatus(302);
        expect(Page::find($page->id))->toBeNull()
            ->and(Page::withTrashed()->find($page->id)->trashed())->toBeTrue();

        $this->post("/backend/cms/pages/restore/{$page->id}")->assertStatus(302);
        expect(Page::find($page->id))->not->toBeNull();

        $this->delete("/backend/cms/pages/force-delete/{$page->id}")->assertStatus(302);
        expect(Page::withTrashed()->find($page->id))->toBeNull()
            ->and(SectionConfig::withTrashed()->where('page_slug', 'coastal-initiative')->count())->toBe(0)
            ->and(CustomSectionData::withTrashed()->where('page_slug', 'coastal-initiative')->count())->toBe(0);
    });
});
