<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Override;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Creates the application and refuses to run against a non-testing database.
     *
     * The suite uses RefreshDatabase, which drops every table: running it on the
     * development database would wipe it. The database name must end with
     * "_testing" (parallel runs append "_test_<n>"), or be an in-memory SQLite one.
     */
    #[Override]
    public function createApplication(): Application
    {
        $application = parent::createApplication();

        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($database !== ':memory:' && preg_match('/_testing(_test_\d+)?$/', $database) !== 1) {
            throw new RuntimeException(sprintf(
                'Refusing to run tests on database "%s" (connection "%s"): its name must end with "_testing". '
                . 'Start the test database (docker compose -f compose.testing.yaml up -d --wait) '
                . 'and create .env.testing (see docs/testing.md).',
                $database,
                $connection,
            ));
        }

        return $application;
    }
}
