<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Generates the API contract (Scribe: storage/app/scribe/openapi.yaml and collection.json, plus the docs page) the same
 * way on every machine (ticket #792): against an empty in-memory SQLite database instead of the local one, with a fixed
 * base URL and random seed, and without the cached Scribe edits in .scribe. CI runs this and fails on
 * `git diff --exit-code storage/app/scribe`, so a route or docblock change without a regenerated contract is caught.
 */
class GenerateApiContract extends Command
{
    /** Shown as server in the contract; the real URL per environment is in the contract matrix. */
    public const BASE_URL = 'https://crm.example.test';

    private const CONNECTION = 'api_contract';

    protected $signature = 'api-contract:generate';

    protected $description = 'Genereert het API-contract (Scribe/OpenAPI) reproduceerbaar; CI controleert daarna op afwijkingen';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Niet in productie: het contract wordt in ontwikkeling of CI gegenereerd.');

            return self::FAILURE;
        }

        config([
            'database.connections.'.self::CONNECTION => [
                'driver'                  => 'sqlite',
                'database'                => ':memory:',
                'prefix'                  => '',
                'foreign_key_constraints' => true,
            ],
            'database.default'                        => self::CONNECTION,
            'scribe.base_url'                         => self::BASE_URL,
            'scribe.database_connections_to_transact' => [self::CONNECTION],
            'telescope.enabled'                       => false,
            'telescope.storage.database.connection'   => self::CONNECTION,
        ]);
        DB::setDefaultConnection(self::CONNECTION);

        $this->callSilently('migrate', ['--database' => self::CONNECTION, '--force' => true]);

        // Scribe picks enum and boolean examples with mt_rand-based helpers; a fixed seed gives the same picks.
        mt_srand(1234);

        return $this->call('scribe:generate', ['--force' => true, '--no-interaction' => true]);
    }
}
