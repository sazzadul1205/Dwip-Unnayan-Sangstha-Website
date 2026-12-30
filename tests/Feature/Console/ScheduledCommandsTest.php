<?php

use App\Models\AuditLog;
use App\Models\JobListing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Command\Command;

describe('Scheduled & maintenance Artisan commands', function () {
    it('runs jobs:update-status without an authenticated user to activate scheduled and deactivate expired jobs', function () {
        $toActivate = JobListing::factory()->create([
            'is_active' => false,
            'publish_at' => now()->subMinute(),
            'application_deadline' => now()->addDays(10),
        ]);

        $staysInactive = JobListing::factory()->create([
            'is_active' => false,
            'publish_at' => now()->addDays(2),
            'application_deadline' => now()->addDays(10),
        ]);

        $toDeactivate = JobListing::factory()->create([
            'is_active' => true,
            'publish_at' => now()->subDays(10),
            'application_deadline' => now()->subMinute(),
        ]);

        $staysActive = JobListing::factory()->create([
            'is_active' => true,
            'publish_at' => now()->subDays(2),
            'application_deadline' => now()->addDays(5),
        ]);

        $this->artisan('jobs:update-status')
            ->assertExitCode(Command::SUCCESS);

        expect($toActivate->fresh()->is_active)->toBeTrue()
            ->and($staysInactive->fresh()->is_active)->toBeFalse()
            ->and($toDeactivate->fresh()->is_active)->toBeFalse()
            ->and($staysActive->fresh()->is_active)->toBeTrue();
    });

    it('supports audit:prune dry-run, prunes old entries while keeping recent ones, and rejects invalid days', function () {
        $old = AuditLog::create([
            'event' => 'test.old',
            'description' => 'Old entry',
            'method' => 'GET',
        ]);
        $recent = AuditLog::create([
            'event' => 'test.recent',
            'description' => 'Recent entry',
            'method' => 'GET',
        ]);

        // Force older created_at in case Eloquent overwrote it.
        AuditLog::where('id', $old->id)->update(['created_at' => now()->subDays(60)]);
        AuditLog::where('id', $recent->id)->update(['created_at' => now()->subDays(5)]);

        $this->artisan('audit:prune', ['--days' => -1])
            ->assertExitCode(Command::INVALID);

        $this->artisan('audit:prune', ['--days' => 30, '--dry-run' => true])
            ->assertExitCode(Command::SUCCESS);

        expect(AuditLog::find($old->id))->not->toBeNull()
            ->and(AuditLog::find($recent->id))->not->toBeNull();

        $this->artisan('audit:prune', ['--days' => 30])
            ->assertExitCode(Command::SUCCESS);

        expect(AuditLog::find($old->id))->toBeNull()
            ->and(AuditLog::find($recent->id))->not->toBeNull()
            ->and(AuditLog::where('event', AuditLog::PRUNED)->exists())->toBeTrue();
    });

    it('supports logs:prune dry-run, prunes only expired log lines, and rejects invalid days', function () {
        $logTypes = array_keys((array) config('system-logs.log_types', []));
        $channel = $logTypes[0] ?? 'system';
        $logPath = storage_path("logs/{$channel}.log");
        $existed = File::exists($logPath);
        $original = $existed ? File::get($logPath) : null;

        try {
            $oldDate = now()->subDays(60)->format('Y-m-d H:i:s');
            $recentDate = now()->subDays(2)->format('Y-m-d H:i:s');

            File::ensureDirectoryExists(dirname($logPath));
            File::put($logPath, "[{$oldDate}] testing.INFO: Old log entry\n[{$recentDate}] testing.INFO: Recent log entry\n");

            $this->artisan('logs:prune', ['--days' => -1])
                ->assertExitCode(Command::INVALID);

            $this->artisan('logs:prune', ['--days' => 30, '--dry-run' => true])
                ->assertExitCode(Command::SUCCESS);

            $afterDryRun = File::get($logPath);
            expect($afterDryRun)->toContain('Old log entry')
                ->and($afterDryRun)->toContain('Recent log entry');

            $this->artisan('logs:prune', ['--days' => 30])
                ->assertExitCode(Command::SUCCESS);

            $afterPrune = File::get($logPath);
            expect($afterPrune)->not->toContain('Old log entry')
                ->and($afterPrune)->toContain('Recent log entry');
        } finally {
            if ($existed && $original !== null) {
                File::put($logPath, $original);
            } elseif (File::exists($logPath)) {
                File::delete($logPath);
            }
        }
    });

    it('clears the dedicated frontend cache store via frontend:clear-cache --all', function () {
        Cache::store('frontend')->put('test_page_key', 'cached-value', 300);
        expect(Cache::store('frontend')->get('test_page_key'))->toBe('cached-value');

        $this->artisan('frontend:clear-cache', ['--all' => true])
            ->assertExitCode(Command::SUCCESS);

        expect(Cache::store('frontend')->has('test_page_key'))->toBeFalse();
    });
});
