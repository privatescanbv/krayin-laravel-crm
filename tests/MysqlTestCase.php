<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;

/**
 * Tests that need real MySQL behaviour (row locks, several connections), outside the SQLite suite.
 * Only runs with MYSQL_TEST_* variables pointing at a throwaway database whose name ends in "_test":
 * every run rebuilds all its tables.
 */
abstract class MysqlTestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        $database = (string) getenv('MYSQL_TEST_DATABASE');

        if (! str_ends_with($database, '_test')) {
            $this->markTestSkipped('Set MYSQL_TEST_HOST/PORT/DATABASE/USERNAME/PASSWORD (database name ending in _test).');
        }

        config([
            'database.default'                     => 'mysql',
            'database.connections.mysql.host'      => getenv('MYSQL_TEST_HOST') ?: '127.0.0.1',
            'database.connections.mysql.port'      => getenv('MYSQL_TEST_PORT') ?: '3306',
            'database.connections.mysql.database'  => $database,
            'database.connections.mysql.username'  => getenv('MYSQL_TEST_USERNAME') ?: 'root',
            'database.connections.mysql.password'  => (string) getenv('MYSQL_TEST_PASSWORD'),
            'telescope.enabled'                    => false,
            'services.keycloak.client_id'          => null,
            'mail.default'                         => 'array',
            'sentry.dsn'                           => null,
        ]);

        app('db')->purge('mysql');

        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    /**
     * Environment for child processes that act as separate sessions on the same database.
     *
     * @return array<string, string>
     */
    protected function childProcessEnvironment(): array
    {
        $connection = config('database.connections.mysql');

        return [
            'APP_ENV'           => 'testing',
            'APP_KEY'           => (string) config('app.key'),
            'DB_CONNECTION'     => 'mysql',
            'DB_HOST'           => (string) $connection['host'],
            'DB_PORT'           => (string) $connection['port'],
            'DB_DATABASE'       => (string) $connection['database'],
            'DB_USERNAME'       => (string) $connection['username'],
            'DB_PASSWORD'       => (string) $connection['password'],
            'CACHE_STORE'       => 'array',
            'QUEUE_CONNECTION'  => 'sync',
            'TELESCOPE_ENABLED' => 'false',
            'PATH'              => (string) getenv('PATH'),
        ];
    }
}
