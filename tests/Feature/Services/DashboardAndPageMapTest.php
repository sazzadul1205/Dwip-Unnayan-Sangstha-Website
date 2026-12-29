<?php

use App\Models\Application;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\JobView;
use App\Models\NewsletterCampaign;
use App\Models\NewsletterSubscription;
use App\Models\pages\Blog;
use App\Models\pages\Page;
use App\Models\pages\Program;
use App\Models\pages\Publication;
use App\Models\pages\SectionConfig;
use App\Services\ContentService;
use App\Services\DashboardMetrics;
use App\Services\PageMapService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Cache::flush();
    Cache::store('frontend')->flush();
});

describe('DashboardMetrics service', function () {
    it('returns platform KPIs, gap-filled time series, funnel, distributions, and health metrics', function () {
        $category = JobCategory::factory()->create(['is_active' => true]);

        $lowViewJob = JobListing::factory()->create([
            'category_id' => $category->id,
            'is_active' => true,
            'application_deadline' => now()->addDays(15),
        ]);
        $highViewJob = JobListing::factory()->create([
            'category_id' => $category->id,
            'is_active' => true,
            'application_deadline' => now()->addDays(15),
        ]);

        // Low-view job has 2 views (< 10 floor -> conversion_rate must be null)
        JobView::factory()->count(2)->create(['job_listing_id' => $lowViewJob->id]);
        Application::factory()->create([
            'job_listing_id' => $lowViewJob->id,
            'status' => Application::STATUS_SHORTLISTED,
            'ats_calculation_status' => Application::ATS_COMPLETED,
            'ats_score' => ['percentage' => 80],
        ]);

        // High-view job has 12 views (>= 10 floor -> numeric conversion_rate)
        JobView::factory()->count(12)->create(['job_listing_id' => $highViewJob->id]);
        Application::factory()->count(3)->create([
            'job_listing_id' => $highViewJob->id,
            'status' => Application::STATUS_PENDING,
            'ats_calculation_status' => Application::ATS_PENDING,
            'created_at' => now()->subMinutes(45), // stuck ATS (> 30 min)
        ]);

        // Orphan active CMS page (no sections)
        $orphanPage = Page::factory()->create(['slug' => 'orphan-metrics-page', 'is_active' => true]);
        $configuredPage = Page::factory()->create(['slug' => 'configured-metrics-page', 'is_active' => true]);
        SectionConfig::factory()->create(['page_slug' => $configuredPage->slug, 'is_enabled' => true]);

        NewsletterSubscription::factory()->create(['status' => 'subscribed']);
        NewsletterCampaign::create([
            'subject' => 'Monthly Update',
            'content' => '<p>Hello subscribers</p>',
            'status' => NewsletterCampaign::STATUS_COMPLETED,
            'total_subscribers' => 10,
            'sent_count' => 9,
            'failed_count' => 1,
        ]);

        if (DB::getDriverName() === 'mysql') {
            $kpis = DashboardMetrics::platformKpis();
            expect($kpis['jobs']['active'])->toBeGreaterThanOrEqual(2)
                ->and($kpis['applications']['total'])->toBe(4)
                ->and($kpis['engagement']['avg_ats'])->toBe(80.0);
        }

        $series = DashboardMetrics::timeSeries(14);
        foreach (['applications', 'views', 'jobs', 'signups'] as $key) {
            expect($series[$key])->toHaveCount(14);
        }

        $funnel = DashboardMetrics::funnel();
        expect($funnel['overall']['applied'])->toBe(4)
            ->and($funnel['overall']['shortlisted'])->toBe(1);

        $topJobs = collect(DashboardMetrics::topJobs(10)['by_views'])->keyBy('id');
        expect($topJobs[$lowViewJob->id]['conversion_rate'])->toBeNull()
            ->and($topJobs[$highViewJob->id]['conversion_rate'])->toBe(25.0);

        $cms = DashboardMetrics::cmsHealth();
        expect($cms['integrity']['orphan_page_list'])->toContain($orphanPage->slug)
            ->and($cms['integrity']['orphan_page_list'])->not->toContain($configuredPage->slug);

        $ats = DashboardMetrics::atsHealth();
        expect($ats['stuck'])->toBeGreaterThanOrEqual(3)
            ->and($ats['completed'])->toBe(1);

        expect(DashboardMetrics::distributions())->toHaveKeys([
            'jobs_by_type',
            'jobs_by_experience',
            'jobs_by_category',
            'jobs_by_location',
        ]);
        expect(DashboardMetrics::topEmployers(5))->toBeArray();
        expect(DashboardMetrics::newsletterHealth()['campaigns']['sent'])->toBe(9);
        expect(DashboardMetrics::applicantPool())->toHaveKey('profiles_total');
        expect(DashboardMetrics::recentActivity(5))->not->toBeEmpty();
    });
});

describe('PageMapService', function () {
    it('builds structured page maps, unique active public URLs, and backend routes', function () {
        $activePage = Page::factory()->create(['slug' => 'public-map-page', 'is_active' => true]);
        $inactivePage = Page::factory()->create(['slug' => 'hidden-map-page', 'is_active' => false]);
        $blog = Blog::factory()->create(['slug' => 'map-blog-post', 'is_active' => true]);
        $program = Program::factory()->create(['slug' => 'map-program', 'is_active' => true]);
        $publication = Publication::factory()->create(['slug' => 'map-publication', 'is_active' => true]);
        $job = JobListing::factory()->create(['slug' => 'map-job', 'is_active' => true]);

        $service = new PageMapService(app(ContentService::class));

        $all = $service->getAllPages();
        expect($all)->toHaveKeys(['frontend', 'backend', 'dynamic_content'])
            ->and($all['backend'])->not->toBeEmpty();

        $publicUrls = $service->getPublicUrls();
        expect($publicUrls)->toContain("/{$activePage->slug}")
            ->and($publicUrls)->toContain("/blog/{$blog->slug}")
            ->and($publicUrls)->toContain("/projects-programs/{$program->slug}")
            ->and($publicUrls)->toContain("/publications/{$publication->slug}")
            ->and($publicUrls)->toContain("/jobs/{$job->slug}")
            ->and($publicUrls)->not->toContain("/{$inactivePage->slug}")
            ->and(count($publicUrls))->toBe(count(array_unique($publicUrls)));

        $menu = $service->getAdminMenu();
        expect($menu)->toBeArray()->and($menu)->not->toBeEmpty();

        $tree = $service->getNavigationTree();
        expect($tree)->toBeArray();
    });
});
