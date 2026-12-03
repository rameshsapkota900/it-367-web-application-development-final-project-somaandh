<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Feature tests wipe their database. Refuse to start if DB_DATABASE (for example
     * exported in the shell) points at anything but a database made for tests,
     * so a test run can never erase the development data.
     * CI (GitHub Actions sets CI=true) creates a throw-away database and is exempt.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (! str_ends_with($database, '_test') && $database !== ':memory:' && ! getenv('CI')) {
            throw new RuntimeException("Refusing to run tests on database \"{$database}\": its name must end in _test. Check DB_DATABASE.");
        }
    }
}
