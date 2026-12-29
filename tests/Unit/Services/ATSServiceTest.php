<?php

use App\Models\Application;
use App\Models\JobListing;
use App\Services\ATSService;
use Illuminate\Support\Facades\Storage;

/**
 * Helper to create a valid minimal .docx archive containing the given text.
 */
function createFakeDocxOnDisk(string $relativePath, string $text): void
{
    $fullPath = Storage::disk('public')->path($relativePath);
    $dir = dirname($fullPath);
    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $zip = new ZipArchive;
    if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("Unable to create DOCX at {$fullPath}");
    }

    $escaped = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $xml = <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:body>
    <w:p><w:r><w:t>{$escaped}</w:t></w:r></w:p>
  </w:body>
</w:document>
XML;

    $zip->addFromString('word/document.xml', $xml);
    $zip->close();
}

/**
 * Helper to create a real PDF file using FPDF on the fake public disk.
 */
function createFakePdfOnDisk(string $relativePath, string $text): void
{
    $fullPath = Storage::disk('public')->path($relativePath);
    $dir = dirname($fullPath);
    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $pdf = new \FPDF;
    $pdf->AddPage();
    $pdf->SetFont('Arial', '', 12);
    $pdf->MultiCell(0, 8, $text);
    $pdf->Output('F', $fullPath);
}

beforeEach(function () {
    Storage::fake('public');
    $this->service = new ATSService;
});

describe('ATSService security invariant', function () {
    it('does not contain shell_exec calls', function () {
        $source = file_get_contents(app_path('Services/ATSService.php'));
        expect($source)->not->toBeFalse();
        expect($source)->not->toContain('shell_exec(');
    });
});

describe('ATSService resume parsing and scoring', function () {
    it('scores a DOCX resume with exact word boundaries and multi-word phrases', function () {
        $resumePath = 'cvs/candidate.docx';
        createFakeDocxOnDisk(
            $resumePath,
            'Experienced PHP developer skilled in Laravel, React, and Project Management. Anti-phishing awareness.'
        );

        $job = JobListing::factory()->create([
            'keywords' => ['  PHP  ', 'laravel', 'Laravel', 'project management', 'phish', 'docker'],
        ]);
        $application = Application::factory()->create([
            'job_listing_id' => $job->id,
            'resume_path' => $resumePath,
        ]);

        $result = $this->service->calculateScore($application, $job);

        expect($result['total_keywords'])->toBe(5)
            ->and($result['matched_count'])->toBe(3)
            ->and($result['matched_keywords'])->toContain('php', 'laravel', 'project management')
            ->and($result['missing_keywords'])->toContain('phish', 'docker')
            ->and($result['percentage'])->toBe(60.0)
            ->and($result['analysis']['level'])->toBe('Good')
            ->and($result['analysis']['color'])->toBe('blue');
    });

    it('scores a real PDF resume parsed via smalot/pdfparser', function () {
        $resumePath = 'cvs/candidate.pdf';
        createFakePdfOnDisk(
            $resumePath,
            'Senior Software Engineer with Laravel, MySQL, TypeScript, Tailwind, and Docker experience.'
        );

        $job = JobListing::factory()->create([
            'keywords' => ['laravel', 'mysql', 'typescript', 'tailwind', 'docker'],
        ]);
        $application = Application::factory()->create([
            'job_listing_id' => $job->id,
            'resume_path' => $resumePath,
        ]);

        $result = $this->service->calculateScore($application, $job);

        expect($result['percentage'])->toBe(100.0)
            ->and($result['matched_count'])->toBe(5)
            ->and($result['analysis']['level'])->toBe('Excellent')
            ->and($result['analysis']['color'])->toBe('green')
            ->and($result['analysis']['suggestions'][0])->toContain('all detected keywords');
    });

    it('extracts printable text from legacy DOC files without shell_exec', function () {
        $resumePath = 'cvs/legacy.doc';
        Storage::disk('public')->put($resumePath, "\xD0\xCF\x11\xE0Skills: Monitoring Evaluation Finance\x00\x00");

        $job = JobListing::factory()->create([
            'keywords' => ['monitoring', 'evaluation', 'accounting', 'grant', 'budget'],
        ]);
        $application = Application::factory()->create([
            'job_listing_id' => $job->id,
            'resume_path' => $resumePath,
        ]);

        $result = $this->service->calculateScore($application, $job);

        expect($result['percentage'])->toBe(40.0)
            ->and($result['analysis']['level'])->toBe('Fair')
            ->and($result['analysis']['color'])->toBe('yellow');
    });

    it('returns Needs Improvement tier when score is below 40 percent', function () {
        $resumePath = 'cvs/minimal.docx';
        createFakeDocxOnDisk($resumePath, 'Entry level candidate with Excel skills.');

        $job = JobListing::factory()->create([
            'keywords' => ['excel', 'python', 'kubernetes', 'terraform'],
        ]);
        $application = Application::factory()->create([
            'job_listing_id' => $job->id,
            'resume_path' => $resumePath,
        ]);

        $result = $this->service->calculateScore($application, $job);

        expect($result['percentage'])->toBe(25.0)
            ->and($result['analysis']['level'])->toBe('Needs Improvement')
            ->and($result['analysis']['color'])->toBe('red')
            ->and($result['analysis']['suggestions'])->not->toBeEmpty();
    });

    it('handles missing resume, missing file, unsupported extension, empty keywords, and corrupt DOCX gracefully', function () {
        $jobWithKeywords = JobListing::factory()->create(['keywords' => ['php', 'laravel']]);
        $jobWithoutKeywords = JobListing::factory()->create(['keywords' => []]);

        // Missing resume path
        $noResume = Application::factory()->create(['job_listing_id' => $jobWithKeywords->id, 'resume_path' => null]);
        $r1 = $this->service->calculateScore($noResume, $jobWithKeywords);
        expect($r1['percentage'])->toBe(0)->and($r1['analysis']['level'])->toBe('Error')->and($r1)->toHaveKey('error');

        // Non-existent file
        $missingFile = Application::factory()->create(['job_listing_id' => $jobWithKeywords->id, 'resume_path' => 'cvs/ghost.pdf']);
        $r2 = $this->service->calculateScore($missingFile, $jobWithKeywords);
        expect($r2['percentage'])->toBe(0)->and($r2['error'])->toContain('not found');

        // Unsupported file extension
        Storage::disk('public')->put('cvs/notes.txt', 'php laravel');
        $unsupported = Application::factory()->create(['job_listing_id' => $jobWithKeywords->id, 'resume_path' => 'cvs/notes.txt']);
        $r3 = $this->service->calculateScore($unsupported, $jobWithKeywords);
        expect($r3['percentage'])->toBe(0)->and($r3['error'])->toContain('Unsupported file format');

        // Empty job keywords
        createFakeDocxOnDisk('cvs/valid.docx', 'Experienced PHP and Laravel engineer.');
        $noKwApp = Application::factory()->create(['job_listing_id' => $jobWithoutKeywords->id, 'resume_path' => 'cvs/valid.docx']);
        $r4 = $this->service->calculateScore($noKwApp, $jobWithoutKeywords);
        expect($r4['percentage'])->toBe(0)->and($r4['error'])->toContain('No keywords');

        // Corrupt DOCX
        Storage::disk('public')->put('cvs/corrupt.docx', 'not a real zip archive');
        $corrupt = Application::factory()->create(['job_listing_id' => $jobWithKeywords->id, 'resume_path' => 'cvs/corrupt.docx']);
        $r5 = $this->service->calculateScore($corrupt, $jobWithKeywords);
        expect($r5['percentage'])->toBe(0)->and($r5['analysis']['level'])->toBe('Error');
    });
});
