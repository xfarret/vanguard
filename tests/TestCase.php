<?php

declare(strict_types=1);

namespace Tests;

use App\Support\ServerConnection\ServerConnectionManager;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Override;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * The temporary directory of this test process, created on first use.
     */
    private static ?string $processDirectory = null;

    /**
     * The caches the tests write, redirected to the test process directory.
     *
     * Some tests run the real cache commands (vanguard:refresh runs config:cache,
     * route:cache, view:cache and optimize): written to bootstrap/cache, a cached
     * config of the testing environment would then be used by the development
     * application, and would point the next test runs at the development database.
     *
     * @var array<string, string>
     */
    private const array CACHE_FILES = [
        'APP_CONFIG_CACHE' => 'bootstrap/config.php',
        'APP_ROUTES_CACHE' => 'bootstrap/routes-v7.php',
        'APP_EVENTS_CACHE' => 'bootstrap/events.php',
    ];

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
        $this->isolateCaches();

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

        $this->isolateSshKeys($application);

        // Other caches written under bootstrap/cache, such as the blade-icons manifest of `optimize`.
        $application->useBootstrapPath($this->processDirectory() . '/bootstrap');

        return $application;
    }

    /**
     * The temporary directory of this test process, removed when the process ends.
     */
    private function processDirectory(): string
    {
        if (self::$processDirectory === null) {
            $path = sys_get_temp_dir() . '/vanguard-tests-' . getmypid();

            foreach (['/app', '/bootstrap/cache', '/framework/views'] as $directory) {
                if (! is_dir($path . $directory)) {
                    mkdir($path . $directory, 0700, true);
                }
            }

            register_shutdown_function(static fn (): bool => (new Filesystem)->deleteDirectory($path));
            self::$processDirectory = $path;
        }

        return self::$processDirectory;
    }

    /**
     * Point the config, route, event and compiled view caches at the test process
     * directory, and start every test without cached config, routes or events.
     */
    private function isolateCaches(): void
    {
        $directory = $this->processDirectory();

        $variables = ['VIEW_COMPILED_PATH' => $directory . '/framework/views'];

        foreach (self::CACHE_FILES as $variable => $file) {
            $variables[$variable] = $directory . '/' . $file;

            if (is_file($variables[$variable])) {
                unlink($variables[$variable]);
            }
        }

        foreach ($variables as $variable => $value) {
            putenv($variable . '=' . $value);
            $_ENV[$variable] = $value;
            $_SERVER[$variable] = $value;
        }
    }

    /**
     * Keep the tests away from the real SSH keys of storage/app/ssh.
     *
     * Some tests generate, move and delete the SSH keys (test_create_keys(),
     * GenerateSSHKeyCommand): they work on the storage directory of the test process.
     */
    private function isolateSshKeys(Application $application): void
    {
        $directory = $this->processDirectory();
        $sshPath = $directory . '/app/ssh';

        $application->useStoragePath($directory);

        config([
            'app.ssh.private_key' => $sshPath . '/key',
            'app.ssh.public_key' => $sshPath . '/key.pub',
        ]);

        ServerConnectionManager::defaultPrivateKey($sshPath);
    }
}
