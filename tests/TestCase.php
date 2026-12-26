<?php

namespace Tests;

use App\Models\Event;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Event::current() is cached in a static, which outlives a test's fresh database.
        Event::forgetCurrent();
        // Backups of their own, empty for each test: never the real ones, and none left over from another test.
        config(['genalpha.backup_dir' => storage_path('framework/testing/backups')]);
        app(BackupService::class)->deleteAll();
    }

    /** As if the password was just given (exports and sends ask for it again otherwise; roadmap v3, J2). */
    protected function confirmed(): static
    {
        return $this->withSession(['auth.password_confirmed_at' => time()]);
    }
}
