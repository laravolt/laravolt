<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Acl;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Tests\FeatureTest;

class AclServiceTest extends FeatureTest
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Clear any built-in permissions
        app('laravolt.acl')->clearPermissions();
    }

    public function test_initial_permissions()
    {
        $service = app('laravolt.acl');
        $this->assertEmpty($service->permissions());
    }

    public function test_register_permission_single()
    {
        $service = app('laravolt.acl');
        $service->registerPermission('create-user');
        $this->assertSame(['create-user'], $service->permissions());
    }

    public function test_register_permission_array()
    {
        $service = app('laravolt.acl');
        $service->registerPermission(['create-user', 'edit-user']);
        $this->assertSame(['create-user', 'edit-user'], $service->permissions());
    }

    public function test_sync_permission_without_refresh()
    {
        $service = app('laravolt.acl');
        $service->registerPermission(['create-user']);
        $service->syncPermission(false);

        $this->seeInDatabase('acl_permissions', ['name' => 'create-user']);
    }

    public function test_sync_permission_and_got_ordered_collection()
    {
        $service = app('laravolt.acl');
        $service->registerPermission(['delete', 'approve', 'edit']);
        $permissions = $service->syncPermission(false);

        $this->assertSame('approve', $permissions->first()['name']);
        $this->assertSame('edit', $permissions->last()['name']);
    }

    public function test_sync_permission_and_delete_missing_records()
    {
        $service = app('laravolt.acl');
        $service->registerPermission(['delete', 'approve', 'edit']);
        $permissions = $service->syncPermission(false);

        // approve is missing, so it should be deleted from database
        $service->clearPermissions();
        $service->registerPermission(['delete', 'edit']);
        $permissions = $service->syncPermission(false);

        $this->assertSame('Deleted', $permissions->first()['status']);
    }

    public function test_sync_permission_with_refresh()
    {
        $service = app('laravolt.acl');
        $service->registerPermission(['delete', 'approve', 'edit']);
        $permissions = $service->syncPermission(true);

        $service->clearPermissions();
        $service->registerPermission(['delete', 'edit']);
        $permissions = $service->syncPermission(true);

        $this->assertSame(['approve' => 'Deleted', 'delete' => 'No Change', 'edit' => 'No Change'], $permissions->pluck('status', 'name')->all());
    }

    public function test_refresh_keeps_the_permissions_of_roles(): void
    {
        $service = app('laravolt.acl');
        $service->registerPermission(['posts.edit', 'posts.delete']);
        $service->syncPermission();
        DB::table('acl_permissions')->where('name', 'posts.edit')->update(['description' => 'Edit posts']);
        $admin = tap(Role::query()->create(['name' => 'admin']))->syncPermission(['*']);
        $editor = tap(Role::query()->create(['name' => 'editor']))->syncPermission(['posts.edit']);
        $user = User::query()->forceCreate(['name' => 'Editor', 'email' => 'editor@example.test', 'password' => 'first-password', 'status' => 'ACTIVE', 'timezone' => 'UTC']);
        $user->assignRole($editor);
        $rows = fn (): array => [
            DB::table('acl_permissions')->orderBy('name')->get(['id', 'name', 'description'])->all(),
            DB::table('acl_permission_role')->orderBy('role_id')->orderBy('permission_id')->get()->all(),
        ];
        $before = $rows();

        // A list that was cached before the permission of the role changed.
        Cache::put("users.{$user->getKey()}.permissions", [], 3600);
        $service->clearPermissions();
        $service->registerPermission(['posts.delete', 'posts.edit']);
        $service->syncPermission(true);

        $this->assertEquals($before, $rows());
        $this->assertSame(['*'], $admin->fresh()->permissions->pluck('name')->all());
        $this->assertSame(['posts.edit'], $editor->fresh()->permissions->pluck('name')->all());
        $this->assertTrue(User::query()->find($user->getKey())->hasPermission('posts.edit'));
    }

    public function test_sync_permission_keeps_the_wildcard_permission()
    {
        $permissionModel = config('laravolt.epicentrum.models.permission');
        $permissionModel::create(['name' => '*']);

        $service = app('laravolt.acl');
        $service->registerPermission(['create-user', 'edit-user']);
        $items = $service->syncPermission(false);

        $this->seeInDatabase('acl_permissions', ['name' => '*']);
        $this->assertNotContains('*', $items->where('status', 'Deleted')->pluck('name')->all());
    }
}
