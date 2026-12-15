<?php

namespace Tests;

use App\Support\TestingDatabaseGuard;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        TestingDatabaseGuard::assertIsolated(
            (string) config('database.default'),
            config('database.connections.'.config('database.default').'.database')
        );
    }
}
