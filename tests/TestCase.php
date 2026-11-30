<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (class_exists(\Illuminate\Support\Facades\DB::class)) {
            try {
                \Illuminate\Support\Facades\DB::statement("SET TIMEZONE TO 'UTC'");
            } catch (\Throwable $exception) {
                // Ignore when the database is not available (e.g. unit tests).
            }
        }
    }
}
