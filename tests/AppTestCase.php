<?php

declare(strict_types=1);

namespace Laravolt\Tests;

use Orchestra\Testbench\TestCase;

/**
 * Boots the providers an application loads through package discovery.
 */
abstract class AppTestCase extends TestCase
{
    use Bootstrap {
        getPackageProviders as bootstrapPackageProviders;
    }

    protected function getPackageProviders($app)
    {
        return array_values(array_unique(array_merge(
            [
                \Akaunting\Setting\Provider::class,
                \Lavary\Menu\ServiceProvider::class,
                \Kirschbaum\PowerJoins\PowerJoinsServiceProvider::class,
                \Laravolt\Support\SupportServiceProvider::class,
            ],
            $this->bootstrapPackageProviders($app)
        )));
    }

    /**
     * The package migrations create the users table themselves since 6.x.
     */
    protected function loadLaravelMigrations($database = []): void
    {
        if (glob(__DIR__.'/../database/migrations/*_create_users_table.php') === []) {
            parent::loadLaravelMigrations($database);
        }
    }
}
