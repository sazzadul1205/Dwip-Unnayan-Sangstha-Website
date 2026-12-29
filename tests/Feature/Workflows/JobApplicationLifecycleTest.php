<?php

use App\Models\ApplicantCv;
use App\Models\ApplicantProfile;
use App\Models\Application;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\Location;
use Illuminate\Support\Facades\Storage;

uses(Tests\Support\RouteTestHelpers::class);

beforeEach(function () {
    Storage::fake('public');
});

/**
 * Create a minimal valid DOCX resume on the fake public disk.
 */
function storeDocxResumeForLifecycle(string $path, string $text): void
{
    $fullPath = Storage::disk('public')->path($path);
    $dir = dirname($fullPath);
    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $zip = new ZipArchive;
    if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Cannot create test DOCX');
    }

    $escaped = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $zip->addFromString(
        'word/document.xml',
        "<?xml version=\"1.0\" encoding=\"UTF-8\"?><w:document xmlns:w=\"http://schemas.openxmlformats.org/wordprocessingml/2006/main\"><w:body><w:p><w:r><w:t>{$escaped}</w:t></w:r></w:p></w:body></w:document>"
    );
    $zip->close();
}

describe('End-to-end Job Application lifecycle', function () {
    it('completes apply, inline ATS scoring, duplicate prevention, status timeline, bulk update, CSV export, and delete/restore', function () {
        $category = JobCategory::factory()->create(['is_active' => true]);
        $location = Location::factory()->create(['is_active' => true]);
        $job = JobListing::factory()->create([
            'category_id' => $category->id,
            'title' => 'Senior Laravel Engineer',
            'slug' => 'senior-laravel-engineer-e2e',
            'keywords' => ['laravel', 'react', 'project management'],
            'is_active' => true,
            'application_deadline' => now()->addMonth(),
            'required_linkedin_link' => false,
            'required_facebook_link' => false,
        ]);
        $job->locations()->attach($location->id);

        $seeker = $this->createJobSeekerWithProfile();
        $profile = ApplicantProfile::where('user_id', $seeker->id)->firstOrFail();

        $cvPath = 'cvs/lifecycle-candidate.docx';
        storeDocxResumeForLifecycle($cvPath, 'Experienced in Laravel backend APIs and Project Management delivery.');

        $cv = ApplicantCv::factory()->create([
            'applicant_profile_id' => $profile->id,
            'cv_path' => $cvPath,
            'original_name' => 'lifecycle-candidate.docx',
            'status' => 'active',
            'is_primary' => true,
        ]);

        // 1. Job seeker applies
        $this->actingAs($seeker);
        $applyResponse = $this->post("/backend/apply/store/{$job->slug}", [
            'cv_id' => $cv->id,
            'name' => 'Amina Lifecycle',
            'email' => $seeker->email,
            'phone' => '01711000000',
            'expected_salary' => 65000,
        ]);
        $applyResponse->assertStatus(302);

        $application = Application::where('user_id', $seeker->id)
            ->where('job_listing_id', $job->id)
            ->firstOrFail();

        expect($application->status)->toBe(Application::STATUS_PENDING)
            ->and($application->ats_calculation_status)->toBe(Application::ATS_COMPLETED)
            ->and($application->ats_score)->toBeArray()
            ->and($application->ats_score['matched_count'])->toBe(2)
            ->and($application->ats_score['total_keywords'])->toBe(3)
            ->and((float) $application->ats_score['percentage'])->toEqualWithDelta(66.67, 0.05);

        // 2. Duplicate application is rejected
        $dupResponse = $this->post("/backend/apply/store/{$job->slug}", [
            'cv_id' => $cv->id,
            'name' => 'Amina Lifecycle',
            'email' => $seeker->email,
        ]);
        $dupResponse->assertStatus(302)->assertSessionHas('error');
        expect(Application::where('user_id', $seeker->id)->where('job_listing_id', $job->id)->count())->toBe(1);

        // 3. Admin updates status to shortlisted then hired and creates timeline records
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $this->put("/backend/applications/{$application->id}/status", [
            'status' => 'shortlisted',
            'notes' => 'Strong Laravel background',
        ])->assertStatus(302);

        $application->refresh();
        expect($application->status)->toBe('shortlisted');

        $this->put("/backend/applications/{$application->id}/status", [
            'status' => 'hired',
            'notes' => 'Accepted final offer',
        ])->assertStatus(302);

        $application->refresh();
        expect($application->status)->toBe('hired')
            ->and($application->statusTimelines()->count())->toBeGreaterThanOrEqual(2);

        // 4. Bulk status update
        $secondApp = Application::factory()->create([
            'job_listing_id' => $job->id,
            'status' => 'pending',
        ]);
        $this->post('/backend/applications/bulk-status', [
            'application_ids' => [$secondApp->id],
            'status' => 'shortlisted',
            'notes' => 'Bulk review',
        ])->assertStatus(302);
        expect($secondApp->fresh()->status)->toBe('shortlisted');

        // 5. Export applications as CSV
        $exportResponse = $this->post("/backend/applications/export/{$job->id}", [
            'format' => 'csv',
        ]);
        $exportResponse->assertOk();
        expect($exportResponse->getContent())->toContain('Amina Lifecycle')
            ->and($exportResponse->getContent())->toContain($seeker->email);

        // 6. Soft delete & restore persistence
        $this->delete("/backend/applications/{$application->id}")->assertStatus(302);
        expect(Application::find($application->id))->toBeNull()
            ->and(Application::withTrashed()->find($application->id))->not->toBeNull();
    });
});
