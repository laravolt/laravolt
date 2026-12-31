<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Suitable;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Kirschbaum\PowerJoins\PowerJoinsServiceProvider;
use Laravolt\Suitable\AutoSort;
use Laravolt\Suitable\Columns\Text;
use Laravolt\Tests\Bootstrap;
use Laravolt\Ui\TableView;
use Livewire\Livewire;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class SortedCity extends Model
{
    use AutoSort;

    /** @var array<int, string> */
    public static $called = [];

    public $timestamps = false;

    protected $table = 'sorted_cities';

    protected $hidden = ['secret'];

    public function province(): BelongsTo
    {
        return $this->belongsTo(SortedProvince::class, 'province_id');
    }

    public function untypedProvince()
    {
        self::$called[] = 'untypedProvince';

        return $this->belongsTo(SortedProvince::class, 'province_id');
    }

    public function archive()
    {
        self::$called[] = 'archive';
    }

    public function typedArchive(): void
    {
        self::$called[] = 'typedArchive';
    }

    public function withArgument(string $key): BelongsTo
    {
        self::$called[] = 'withArgument';

        return $this->belongsTo(SortedProvince::class, $key);
    }

    protected function notPublic(): BelongsTo
    {
        self::$called[] = 'notPublic';

        return $this->belongsTo(SortedProvince::class, 'province_id');
    }
}

class RegisteredCity extends SortedCity
{
    protected $sortableColumns = ['untypedProvince.name'];
}

class SortedProvince extends Model
{
    public $timestamps = false;

    protected $table = 'sorted_provinces';

    public function country(): BelongsTo
    {
        return $this->belongsTo(SortedCountry::class, 'country_id');
    }
}

class SortedCountry extends Model
{
    public $timestamps = false;

    protected $table = 'sorted_countries';
}

class SortedCityTable extends TableView
{
    /** @var array<int, string> */
    public static $names = [];

    public function data()
    {
        $data = SortedCity::query()->autoSort($this->sortPayload())->get();
        self::$names = $data->pluck('name')->all();

        return $data;
    }

    public function render()
    {
        $this->data();

        return '<div></div>';
    }

    public function columns(): array
    {
        return [Text::make('name', 'Name')->sortable(), Text::make('province', 'Province')->sortable('untypedProvince.name')];
    }
}

/**
 * A sort name comes from the request: only declared names sort, and nothing else is called.
 */
class AutoSortTest extends TestCase
{
    use Bootstrap {
        setUp as bootstrapSetUp;
    }

    protected function setUp(): void
    {
        $this->bootstrapSetUp();
        $this->app->register(PowerJoinsServiceProvider::class);
        config(['suitable.query_string' => ['sort_by' => 'sort', 'sort_direction' => 'direction']]);

        foreach (['sorted_countries' => null, 'sorted_provinces' => 'country_id', 'sorted_cities' => 'province_id'] as $name => $parent) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $table) use ($parent): void {
                $table->increments('id');
                $table->string('name');
                $table->string('secret')->default('');
                if ($parent) {
                    $table->unsignedInteger($parent);
                }
            });
        }

        DB::table('sorted_countries')->insert([['name' => 'B'], ['name' => 'A']]);
        DB::table('sorted_provinces')->insert([['name' => 'Riau', 'country_id' => 1], ['name' => 'Aceh', 'country_id' => 2]]);
        DB::table('sorted_cities')->insert([
            ['name' => 'Dumai', 'province_id' => 1, 'secret' => 'z'],
            ['name' => 'Sabang', 'province_id' => 2, 'secret' => 'a'],
        ]);

        SortedCity::$called = [];
        Route::get('cities', fn () => SortedCity::query()->autoSort()->pluck('sorted_cities.name'));
    }

    public function test_columns_and_declared_relations_sort(): void
    {
        SortedCity::resolveRelationUsing('dynamicProvince', fn ($city) => $city->belongsTo(SortedProvince::class, 'province_id'));

        $this->assertSame(['Dumai', 'Sabang'], $this->sorted('name'));
        $this->assertSame(['Sabang', 'Dumai'], $this->sorted('name', 'desc'));

        foreach (['province.name', 'dynamicProvince.name', 'province.country.name'] as $sort) {
            $this->assertSame(['Sabang', 'Dumai'], $this->sorted($sort), $sort);
            $this->assertSame(['Dumai', 'Sabang'], $this->sorted($sort, 'desc'), $sort);
        }
    }

    public function test_the_model_can_list_its_sortable_columns(): void
    {
        $sort = fn (string $name) => RegisteredCity::query()->autoSort(['sort' => $name, 'direction' => 'asc'])->get()->pluck('name')->all();

        $this->assertSame(['Sabang', 'Dumai'], $sort('untypedProvince.name'));
        $this->assertSame(['Dumai', 'Sabang'], $sort('province.name'), 'a name outside the list is ignored');
    }

    public function test_a_column_marked_sortable_sorts_the_table(): void
    {
        Livewire::test(SortedCityTable::class)->set('direction', 'asc')->set('sort', 'untypedProvince.name');
        $this->assertSame(['Sabang', 'Dumai'], SortedCityTable::$names);

        Livewire::test(SortedCityTable::class)->call('sortBy', 'name')->call('sortBy', 'name');
        $this->assertSame(['Sabang', 'Dumai'], SortedCityTable::$names);
    }

    /** @dataProvider undeclaredNames */
    #[DataProvider('undeclaredNames')]
    public function test_other_names_are_ignored_in_the_query_string(string $sort): void
    {
        $this->assertSame(['Dumai', 'Sabang'], $this->sorted($sort));
        $this->assertNothingHappened();
    }

    /** @dataProvider undeclaredNames */
    #[DataProvider('undeclaredNames')]
    public function test_other_names_are_ignored_in_a_livewire_table(string $sort): void
    {
        if ($sort === 'untypedProvince.name') {
            $this->assertTrue(true); // This table declares it.

            return;
        }

        Livewire::test(SortedCityTable::class)->set('direction', 'asc')->set('sort', $sort);
        $this->assertSame(['Dumai', 'Sabang'], SortedCityTable::$names);

        Livewire::test(SortedCityTable::class)->call('sortBy', $sort);
        $this->assertSame(['Dumai', 'Sabang'], SortedCityTable::$names);
        $this->assertNothingHappened();
    }

    public function test_other_types_and_the_list_itself_cannot_come_from_the_request(): void
    {
        $this->getJson('cities?sort[]=truncate.name')->assertOk()->assertExactJson(['Dumai', 'Sabang']);
        $this->getJson('cities?sort=truncate.name&sortable[]=truncate.name&sortable[names][]=truncate.name')->assertOk();
        $this->json('GET', 'cities', ['sort' => 'truncate.name', 'sortable' => ['truncate.name']])->assertOk();
        $this->assertNothingHappened();
    }

    public static function undeclaredNames(): array
    {
        $methods = ['truncate', 'TRUNCATE', 'delete', 'forceDelete', 'destroy', 'save', 'push', 'touch', 'getConnection', 'newQuery',
            'archive', 'typedArchive', 'withArgument', 'notPublic', 'untypedProvince', 'Province', 'unknown', ''];
        $names = ['secret', 'unknown', 'province.', 'province.secret2', 'province..name', 'name desc', 'name,secret'];

        foreach ($methods as $method) {
            $names[] = $method.'.name';
            $names[] = 'province.'.$method.'.name';
            $names[] = $method.'.province.name';
        }

        return array_combine($names, array_map(fn ($name) => [$name], $names));
    }

    /**
     * @return array<int, string>
     */
    private function sorted(string $sort, string $direction = 'asc'): array
    {
        $response = $this->get('cities?'.http_build_query(['sort' => $sort, 'direction' => $direction]));
        $response->assertOk();

        return $response->json();
    }

    private function assertNothingHappened(): void
    {
        $this->assertSame([], SortedCity::$called);

        foreach (['sorted_cities', 'sorted_provinces', 'sorted_countries'] as $table) {
            $this->assertSame(2, DB::table($table)->count(), $table);
        }
    }
}
