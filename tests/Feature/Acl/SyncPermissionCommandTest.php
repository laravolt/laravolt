<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Acl;

use Illuminate\Support\Facades\Artisan;
use Laravolt\Tests\AppTestCase;

class SyncPermissionCommandTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMockingConsoleOutput();
    }

    public function testSyncPermissionCommand()
    {
        $service = app('laravolt.acl');
        $service->registerPermission('create-user');
        Artisan::call('laravolt:sync-permission');
        $output = Artisan::output();

        $this->assertStringContainsString('create-user', $output);
        $this->assertStringContainsString('1', $output);
        $this->assertStringContainsString('New', $output);
    }

    public function testSyncPermissionCommandWithRefresh()
    {
        $service = app('laravolt.acl');
        $service->registerPermission(['create-user', 'edit-user', 'delete-user']);
        Artisan::call('laravolt:sync-permission');

        $service->clearPermissions();
        $service->registerPermission('create-user');
        Artisan::call('laravolt:sync-permission', ['--refresh' => true]);
        $output = Artisan::output();

        $this->assertMatchesRegularExpression('/\|\s*create-user\s*\|\s*No Change\s*\|/', $output);
        $this->assertMatchesRegularExpression('/\|\s*edit-user\s*\|\s*Deleted\s*\|/', $output);
    }

    public function testSyncPermissionCommandWithDeletedRecords()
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
