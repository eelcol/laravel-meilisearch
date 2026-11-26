<?php

namespace Eelcol\LaravelMeilisearch\Tests;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\LaravelMeilisearchServiceProvider;

class TestCase extends \Orchestra\Testbench\TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // additional setup
    }

    /**
     * Bind a connector to a real Meilisearch instance. The host can be changed with
     * MEILISEARCH_TEST_HOST, which the Docker test matrix uses to test every version.
     */
    protected function useRealMeilisearch(): MeilisearchConnector
    {
        $connector = new MeilisearchConnector([
            'host' => getenv('MEILISEARCH_TEST_HOST') ?: 'http://meilisearch142:7700',
            'key' => getenv('MEILISEARCH_TEST_KEY') ?: 'test',
        ]);

        app()->instance('meilisearch', $connector);

        return $connector;
    }

    /**
     * Skip the current test when the Meilisearch server is older than the given version.
     */
    protected function requiresMeilisearch(string $minimumVersion): void
    {
        $version = ltrim(Meilisearch::getVersion(), 'v');

        if (version_compare($version, $minimumVersion, '<')) {
            $this->markTestSkipped("Requires Meilisearch {$minimumVersion} or newer, server runs {$version}");
        }
    }

    protected function getPackageProviders($app)
    {
        return [
            LaravelMeilisearchServiceProvider::class
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        // perform environment setup
    }

    /**
     * Define database migrations.
     *
     * @return void
     */
    protected function defineDatabaseMigrations()
    {
        //$this->loadMigrationsFrom(__DIR__ . '/database/migrations');

//        $this->artisan('migrate', [
//            //'--database' => 'testbench',
//            '--realpath' => realpath(__DIR__.'/../tests/database/migrations'),
//        ])->run();
//
//        $this->beforeApplicationDestroyed(function () {
//            $this->artisan('migrate:rollback', [
//                //'--database' => 'testbench',
//                '--realpath' => realpath(__DIR__.'/../tests/database/migrations')
//            ])->run();
//        });
    }
}