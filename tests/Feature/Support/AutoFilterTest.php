<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravolt\Suitable\AutoFilter;
use Laravolt\Suitable\AutoSort;
use Laravolt\Support\SupportServiceProvider;
use Laravolt\Tests\Bootstrap;
use Orchestra\Testbench\TestCase;

class FilteredNote extends Model
{
    protected $table = 'filtered_notes';

    protected $hidden = ['secret'];
}

class NoteWithVisibleColumns extends Model
{
    protected $table = 'filtered_notes';

    protected $visible = ['name'];
}

class NoteWithTraits extends Model
{
    use AutoFilter;
    use AutoSort;

    protected $table = 'filtered_notes';

    protected $filterableColumns = ['owner'];

    protected $sortableColumns = ['owner'];
}

/**
 * Filter names and search terms come from the request: names must be columns, terms are data.
 */
class AutoFilterTest extends TestCase
{
    use Bootstrap {
        setUp as bootstrapSetUp;
    }

    protected function setUp(): void
    {
        $this->bootstrapSetUp();
        $this->app->register(SupportServiceProvider::class);
        Schema::dropIfExists('filtered_notes');
        Schema::create('filtered_notes', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('owner');
            $table->string('secret');
        });
        DB::table('filtered_notes')->insert([
            ['name' => 'Alpha', 'owner' => "O'Brien", 'secret' => 'zz-hash'],
            ['name' => 'Beta', 'owner' => 'Siti', 'secret' => 'aa-hash'],
        ]);

        Route::get('table', fn () => DB::table('filtered_notes')->orderBy('id')->autoFilter(['name', 'owner', 'filtered_notes.name'])->pluck('name'));
        Route::get('listed', fn () => DB::table('filtered_notes')->orderBy('id')->autoFilter(['name'])->pluck('name'));
        Route::get('model', fn () => FilteredNote::query()->orderBy('id')->autoFilter()->pluck('name'));
        Route::get('alias', fn () => FilteredNote::query()->from('filtered_notes as n')->autoFilter()->autoSort()->pluck('name'));
        Route::get('subquery', fn () => FilteredNote::query()->fromSub(DB::table('filtered_notes'), 'filtered_notes')->autoFilter()->autoSort()->pluck('name'));
        Route::get('named', fn () => FilteredNote::query()->orderBy('id')->autoFilter('filter')->pluck('name'));
        Route::get('unlisted', fn () => DB::table('filtered_notes')->orderBy('id')->autoFilter()->pluck('name'));
        Route::get('visible', fn () => NoteWithVisibleColumns::query()->orderBy('id')->autoFilter()->autoSort()->pluck('name'));
        Route::get('traits', fn () => NoteWithTraits::query()->autoFilter()->autoSort()->pluck('name'));
        Route::get('sorted', fn () => FilteredNote::query()->autoSort()->pluck('name'));
        Route::get('unlisted-sort', fn () => DB::table('filtered_notes')->autoSort()->pluck('name'));
        Route::get('sorted-table', fn () => DB::table('filtered_notes')->autoSort('sort', 'direction', ['name', 'filtered_notes.owner'])->pluck('name'));
        Route::get('sorted-list', fn () => DB::table('filtered_notes')->autoSort('sort', 'direction', ['name'])->pluck('name'));
        Route::get('search', fn () => FilteredNote::query()->orderBy('id')->whereLike(['name', 'owner'], request('q'))->pluck('name'));
    }

    public function test_columns_of_the_table_filter(): void
    {
        foreach (['table', 'model', 'named'] as $url) {
            $this->names($url, ['name' => 'Alpha'], ['Alpha']);
            $this->names($url, ['name' => 'Beta', 'owner' => 'Siti'], ['Beta']);
            $this->names($url, ['filtered_notes.name' => 'Beta'], ['Beta']);
            $this->names($url, ['name' => ''], ['Alpha', 'Beta']);
        }
    }

    public function test_the_application_can_list_the_columns(): void
    {
        $this->names('listed', ['name' => 'Alpha'], ['Alpha']);
        $this->names('listed', ['owner' => 'Siti'], ['Alpha', 'Beta']);
    }

    public function test_a_query_without_a_model_needs_the_list(): void
    {
        $this->names('unlisted', ['name' => 'Alpha'], ['Alpha', 'Beta']);
        $this->sorted('unlisted-sort', 'name', ['Alpha', 'Beta'], 'desc');
        $this->sorted('unlisted-sort', 'secret', ['Alpha', 'Beta']);
    }

    public function test_hidden_columns_neither_filter_nor_sort(): void
    {
        $this->names('model', ['secret' => 'zz'], ['Alpha', 'Beta']);
        $this->names('model', ['filtered_notes.secret' => 'zz'], ['Alpha', 'Beta']);
        $this->names('visible', ['owner' => 'Siti'], ['Alpha', 'Beta']);
        $this->names('visible', ['name' => 'Beta'], ['Beta']);
        $this->sorted('sorted', 'secret', ['Alpha', 'Beta']);
        $this->sorted('sorted', 'filtered_notes.secret', ['Alpha', 'Beta']);
    }

    public function test_listed_and_visible_columns_sort(): void
    {
        foreach (['sorted', 'sorted-table'] as $url) {
            $this->sorted($url, 'name', ['Beta', 'Alpha'], 'desc');
            $this->sorted($url, 'filtered_notes.owner', ['Beta', 'Alpha'], 'desc');
            $this->sorted($url, 'unknown', ['Alpha', 'Beta'], 'desc');
            $this->sorted($url, 'truncate.x', ['Alpha', 'Beta'], 'desc');
        }
        $this->sorted('sorted-list', 'name', ['Beta', 'Alpha'], 'desc');
        $this->sorted('sorted-list', 'owner', ['Alpha', 'Beta'], 'desc');
        $this->getJson('sorted?sort[]=name&direction=desc')->assertOk()->assertExactJson(['Alpha', 'Beta']);
    }

    public function test_aliases_and_subqueries_work(): void
    {
        $this->names('alias', ['n.name' => 'Beta'], ['Beta']);
        $this->names('subquery', ['name' => 'Beta'], ['Beta']);
        $this->sorted('alias', 'n.name', ['Beta', 'Alpha'], 'desc');
        $this->sorted('subquery', 'name', ['Beta', 'Alpha'], 'desc');
    }

    public function test_a_request_without_names_reads_no_schema(): void
    {
        DB::enableQueryLog();
        $this->getJson('model')->assertOk();
        $this->getJson('sorted-table')->assertOk();
        $this->assertCount(2, DB::getQueryLog());
    }

    public function test_models_with_the_traits_keep_their_own_lists(): void
    {
        config(['suitable.query_string.sort_by' => 'sort', 'suitable.query_string.sort_direction' => 'direction']);
        $this->names('traits', ['owner' => 'Siti'], ['Beta']);
        $this->names('traits', ['name' => 'Beta'], ['Alpha', 'Beta']);
        $this->sorted('traits', 'owner', ['Beta', 'Alpha'], 'desc');
        $this->sorted('traits', 'name', ['Alpha', 'Beta'], 'desc');
    }

    public function test_a_filter_that_is_not_text_is_ignored(): void
    {
        $this->getJson('model?filter[name][]=Beta')->assertOk()->assertExactJson(['Alpha', 'Beta']);
        $this->getJson('model?filter=Beta')->assertOk()->assertExactJson(['Alpha', 'Beta']);
    }

    public function test_other_names_are_ignored(): void
    {
        foreach (['1=0) or (name', "name) like '' or (1=1) or (name", 'unknown', '(select 1)', 'name) union select 1 -- '] as $name) {
            foreach (['table', 'model'] as $url) {
                $this->names($url, ['name' => 'Beta', $name => 'zzz'], ['Beta']);
            }
        }
    }

    public function test_search_terms_are_data(): void
    {
        foreach (["o'bri" => ['Alpha'], 'SITI' => ['Beta'], "zz' or '1'='1" => [], "' or 1=1 -- " => [], '\\' => [], "\\' or 1=1 -- " => [], '' => ['Alpha', 'Beta']] as $term => $names) {
            $this->getJson('search?'.http_build_query(['q' => $term]))->assertOk()->assertExactJson($names);
        }
    }

    private function names(string $url, array $filter, array $expected): void
    {
        $this->getJson($url.'?'.http_build_query(['filter' => $filter]))->assertOk()->assertExactJson($expected);
    }

    private function sorted(string $url, string $sort, array $expected, string $direction = 'asc'): void
    {
        $this->getJson($url.'?'.http_build_query(['sort' => $sort, 'direction' => $direction]))->assertOk()->assertExactJson($expected);
    }
}
