<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\AutoCrud;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Kirschbaum\PowerJoins\PowerJoinsServiceProvider;
use Laravolt\AutoCrud\Tables\ResourceTable;
use Laravolt\Suitable\AutoSort;
use Laravolt\Support\SupportServiceProvider;
use Laravolt\Tests\Bootstrap;
use Livewire\Livewire;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

class CrudNote extends Model
{
    use AutoSort;

    protected $table = 'crud_notes';
}

class CrudOther extends Model
{
    use AutoSort;

    protected $table = 'crud_others';
}

class CrudNoteTable extends ResourceTable
{
    /** @var array<int, string> */
    public static $names = [];

    public function render()
    {
        self::$names = $this->data()->getCollection()->pluck('name')->all();

        return '<div></div>';
    }
}

/**
 * The resource definition is set by the server; the browser cannot replace it.
 */
class ResourceTableTest extends TestCase
{
    use Bootstrap {
        setUp as bootstrapSetUp;
    }

    protected function setUp(): void
    {
        $this->bootstrapSetUp();
        $this->app->register(SupportServiceProvider::class);
        $this->app->register(PowerJoinsServiceProvider::class);
        config(['suitable.query_string' => ['sort_by' => 'sort', 'sort_direction' => 'direction']]);

        foreach (['crud_notes' => 'note', 'crud_others' => 'other'] as $table => $name) {
            Schema::dropIfExists($table);
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->increments('id');
                $blueprint->string('name');
            });
            DB::table($table)->insert([['name' => $name.' b'], ['name' => $name.' a']]);
        }
    }

    public function test_the_table_lists_searches_and_sorts_its_resource(): void
    {
        $this->table()->call('sortBy', 'name');
        $this->assertSame(['note a', 'note b'], CrudNoteTable::$names);

        $this->table()->set('search', 'note b');
        $this->assertSame(['note b'], CrudNoteTable::$names);
    }

    /** @dataProvider changes */
    #[DataProvider('changes')]
    public function test_the_browser_cannot_change_the_resource(string $property, $value): void
    {
        $table = $this->table();
        CrudNoteTable::$names = [];
        $refused = false;

        try {
            $refused = $table->set($property, $value)->lastResponse->getStatusCode() >= 400;
        } catch (Throwable $e) {
            $refused = true;
        }

        $this->assertTrue($refused);
        $this->assertSame([], CrudNoteTable::$names);
    }

    public static function changes(): array
    {
        return [
            'model' => ['resource.model', CrudOther::class],
            'column' => ['resource.schema.0.name', '1=1) or (name'],
            'everything' => ['resource', self::resource(CrudOther::class)],
        ];
    }

    private static function resource(string $model): array
    {
        return [
            'key' => 'notes', 'model' => $model, 'restful_button' => false,
            'schema' => [['name' => 'name', 'type' => 'text', 'label' => 'Name']],
        ];
    }

    private function table()
    {
        return Livewire::test(CrudNoteTable::class, ['resource' => self::resource(CrudNote::class)]);
    }
}
