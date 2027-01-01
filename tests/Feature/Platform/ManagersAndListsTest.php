<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Platform;

use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravolt\AutoCrud\Tables\ResourceTable;
use Laravolt\Fields\Field;
use Laravolt\Platform\Enums\Permission;
use Laravolt\Platform\Models\Role;
use Laravolt\Platform\Models\User;
use Laravolt\Platform\Providers\PlatformServiceProvider;
use Laravolt\Suitable\Columns\BelongsTo;
use Laravolt\Suitable\Columns\MultipleValues;
use Laravolt\Tests\AppTestCase;

class ManagersAndListsTest extends AppTestCase
{
    protected function getPackageProviders($app)
    {
        return array_values(array_unique(array_merge(parent::getPackageProviders($app), [
            \Laravolt\Suitable\ServiceProvider::class,
            \Laravolt\SemanticForm\ServiceProvider::class,
        ])));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
        config(['auth.providers.users.model' => ManagedUser::class, 'laravolt.epicentrum.models.user' => ManagedUser::class]);
    }

    public function test_a_user_manager_edits_members_and_gives_roles_of_the_application(): void
    {
        [$admin, $manager] = $this->people();
        $member = $this->user('member');
        $role = $this->role('editor', ['posts.edit']);

        $this->actingAs($manager)->put(route('epicentrum::account.update', $member->getKey()), $this->account($member, [$role->getKey()], ['name' => 'New Name']))
            ->assertRedirect();

        $this->assertSame('New Name', $member->fresh()->name);
        $this->assertSame(['editor'], $member->fresh()->roles->pluck('name')->all());
    }

    public function test_the_roles_of_a_user_manager_stay_within_their_permissions(): void
    {
        [$admin, $manager] = $this->people();
        $roles = Role::query()->pluck('id')->all();

        $this->actingAs($manager)->put(route('epicentrum::account.update', $manager->getKey()), $this->account($manager, $roles));
        $this->assertSame(['manager'], $manager->fresh()->roles->pluck('name')->all());

        $this->actingAs($manager)->post(route('epicentrum::users.store'), $this->account($this->blank('new'), $roles, ['password' => 'first-password']));
        $new = ManagedUser::query()->where('email', 'new@example.test')->first();
        $this->assertTrue($new === null || $new->roles->isEmpty());
    }

    public function test_the_account_of_an_administrator_is_for_administrators(): void
    {
        [$admin, $manager] = $this->people();

        $this->actingAs($manager)->put(
            route('epicentrum::account.update', $admin->getKey()),
            $this->account($admin, $admin->roles->pluck('id')->all(), ['password' => 'other-password', 'email' => 'other@example.test'])
        );
        $this->assertSame('admin@example.test', $admin->fresh()->email);
        $this->assertFalse(Hash::check('other-password', $admin->fresh()->password));

        $this->actingAs($manager)->delete(route('epicentrum::users.destroy', $admin->getKey()));
        $this->assertNotNull($admin->fresh());
    }

    public function test_an_administrator_is_not_limited(): void
    {
        [$admin, $manager] = $this->people();

        $this->actingAs($admin)->put(route('epicentrum::account.update', $manager->getKey()), $this->account($manager, Role::query()->pluck('id')->all()))
            ->assertRedirect();

        $this->assertCount(2, $manager->fresh()->roles);
    }

    public function test_lookup_rows_are_saved_in_the_collection_of_the_page(): void
    {
        if (! Schema::hasTable('platform_lookup')) {
            $this->artisan('migrate', ['--path' => dirname(__DIR__, 3).'/packages/lookup/database/migrations', '--realpath' => true])->run();
        }
        $collections = ['laravolt.lookup.collections' => [
            'religion' => ['label' => 'Religion', 'data' => ['permission' => 'religion']],
            'official' => ['label' => 'Official', 'data' => ['permission' => 'official']],
        ]];
        // The lookup pages are optional.
        config(['laravolt.platform.features.lookup' => true]);
        $this->app->register(\Laravolt\Lookup\ServiceProvider::class, true);
        Route::getRoutes()->refreshNameLookups();
        config($collections);
        Gate::define(Permission::MANAGE_LOOKUP, fn () => true);
        Gate::define('religion', fn () => true);
        Gate::define('official', fn () => false);

        $this->actingAs($this->user('clerk'))->post(route('lookup::lookup.store', 'religion'), ['lookup' => [
            'parent_key' => ['lookup_key' => 'extra', 'lookup_value' => 'Extra', 'category' => 'official'],
        ]]);
        $this->assertSame(0, DB::table('platform_lookup')->where('category', 'official')->count());

        $this->post(route('lookup::lookup.store', 'religion'), ['lookup' => [['lookup_key' => 'a', 'lookup_value' => 'A']]])->assertRedirect();
        $this->assertSame(1, DB::table('platform_lookup')->where('category', 'religion')->where('lookup_key', 'a')->count());
    }

    public function test_lists_and_forms_show_values_as_text(): void
    {
        $text = '"><b>text</b>';
        $related = new ListedModel(['name' => $text]);
        $row = (new ListedModel(['tags' => [$text]]))->setRelation('author', $related);

        $html = BelongsTo::make('author', 'Author')->cell($row, new Collection, (object) [])
            .MultipleValues::make('tags', 'Tags')->cell($row, new Collection, (object) [])
            .form()->text('name')->value(Str::of($text))->render();

        $this->assertStringContainsString('&lt;b&gt;text', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    public function test_automatic_columns_show_values_as_text(): void
    {
        $table = new class extends ResourceTable
        {
            public function cells(array $types, Model $row): array
            {
                $this->fields = array_map(fn ($name, $type) => compact('name', 'type'), array_keys($types), $types);

                return array_map(fn ($column) => (string) $column->cell($row, new Collection, (object) []), $this->prepareColumns());
            }
        };
        $row = new ListedModel(['title' => 'A & <b>text</b>', 'body' => '<b title="1">rich</b>', 'empty' => null, 'total' => 12.5, 'at' => Carbon::parse('2026-01-02 03:04:05')]);

        $this->assertSame(
            ['A &amp; &lt;b&gt;text&lt;/b&gt;', 'rich', '', '12.5', '2026-01-02 03:04:05'],
            $table->cells(['title' => Field::TEXT, 'body' => Field::REDACTOR, 'empty' => Field::TEXT, 'total' => Field::NUMBER, 'at' => Field::DATE], $row)
        );
    }

    /** @return array{ManagedUser, ManagedUser} */
    private function people(): array
    {
        $admin = $this->user('admin');
        $admin->roles()->attach($this->role('admin', ['*']));
        $manager = $this->user('manager');
        $manager->roles()->attach($this->role('manager', [Permission::MANAGE_USER]));

        $provider = $this->app->getProvider(PlatformServiceProvider::class);
        (fn () => $this->bootAcl(app(GateContract::class)))->call($provider);

        return [$admin->fresh(), $manager->fresh()];
    }

    private function role(string $name, array $permissions): Role
    {
        $role = Role::query()->create(['name' => $name]);
        foreach ($permissions as $permission) {
            $role->addPermission($permission);
        }

        return $role;
    }

    private function blank(string $name): ManagedUser
    {
        return new ManagedUser(['name' => $name, 'email' => $name.'@example.test', 'status' => 'ACTIVE', 'timezone' => 'UTC']);
    }

    private function user(string $name): ManagedUser
    {
        return tap($this->blank($name)->forceFill(['password' => Hash::make('first-password')]))->save();
    }

    private function account(ManagedUser $user, array $roles, array $change = []): array
    {
        return $change + ['name' => $user->name, 'email' => $user->email, 'status' => 'ACTIVE', 'timezone' => 'UTC', 'roles' => $roles];
    }
}

class ManagedUser extends User
{
    protected $table = 'users';

    protected $fillable = ['name', 'email', 'username', 'password', 'status', 'timezone'];

    public function getForeignKey()
    {
        return 'user_id';
    }
}

class ListedModel extends Model
{
    protected $guarded = [];

    public function display()
    {
        return $this->name;
    }

    public function author()
    {
        return $this->belongsTo(self::class);
    }
}
