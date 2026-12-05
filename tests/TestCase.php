<?php

namespace Tests;

use App\Models\Event;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Event::current() is cached in a static, which outlives a test's fresh database.
        Event::forgetCurrent();
    }
}
