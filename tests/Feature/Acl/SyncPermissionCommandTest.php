<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Acl;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravolt\Tests\FeatureTest;

class SyncPermissionCommandTest extends FeatureTest
{
    public function test_sync_permission_command()
    {
        $service = app('laravolt.acl');
        $service->registerPermission('create-user');
        Artisan::call('laravolt:sync-permission');
        $output = Artisan::output();

        $this->assertStringContainsString('create-user', $output);
        $this->assertStringContainsString('1', $output);
        $this->assertStringContainsString('New', $output);
    }

    public function test_sync_permission_command_with_refresh()
    {
        if (DB::getDriverName() === 'sqlsrv') {
            $this->markTestSkipped('--refresh does not work on SQL Server yet: it truncates a table with foreign keys.');
        }

        $service = app('laravolt.acl');
        $service->registerPermission(['create-user', 'edit-user', 'delete-user']);
        Artisan::call('laravolt:sync-permission');

        $service->clearPermissions();
        $service->registerPermission('create-user');
        Artisan::call('laravolt:sync-permission', ['--refresh' => true]);
        $output = Artisan::output();

        $this->assertStringNotContainsString('edit-user', $output);
        $this->assertStringNotContainsString('delete-user', $output);
        $this->assertStringNotContainsString('Deleted', $output);
    }

    public function test_sync_permission_command_with_deleted_records()
    {
        $service = app('laravolt.acl');
        $service->registerPermission(['create-user', 'edit-user', 'delete-user']);
        Artisan::call('laravolt:sync-permission');

        $service->clearPermissions();
        $service->registerPermission('create-user');
        Artisan::call('laravolt:sync-permission');
        $output = Artisan::output();

        $this->assertStringContainsString('edit-user', $output);
        $this->assertStringContainsString('2', $output);
        $this->assertStringContainsString('Deleted', $output);
    }
}
