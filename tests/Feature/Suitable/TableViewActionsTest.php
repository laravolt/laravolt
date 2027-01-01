<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\Suitable;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravolt\Suitable\Columns\Text;
use Laravolt\Suitable\Headers\Search\TextHeader;
use Laravolt\Tests\AppTestCase;
use Laravolt\Ui\TableView;
use Livewire\Livewire;
use Throwable;

class ActionsTable extends TableView
{
    /** @var array<int, string> */
    public static $called = [];

    public function data()
    {
        self::$called[] = 'data';

        return DB::table('action_people')->get();
    }

    public function columns(): array
    {
        return [Text::make('name', 'Name')];
    }

    public function greet(): string
    {
        return 'hello from an action';
    }

    public function render()
    {
        $this->data = $this->resolve('action_people');

        return '<div>'.$this->data->pluck('name')->implode(',').'</div>';
    }
}

/**
 * The browser can call the actions of a table, not its internals.
 */
class TableViewActionsTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('action_people');
        Schema::create('action_people', function ($table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('note');
        });
        DB::table('action_people')->insert(['name' => 'Jane', 'note' => 'hidden-note']);
    }

    /** @dataProvider internals */
    #[\PHPUnit\Framework\Attributes\DataProvider('internals')]
    public function test_internals_are_not_actions(string $method, array $params = []): void
    {
        $table = Livewire::test(ActionsTable::class);
        ActionsTable::$called = [];
        $body = '';

        try {
            $body = $this->answer($table->call($method, ...$params));
            $refused = false;
        } catch (Throwable $e) {
            $refused = true;
        }

        $this->assertStringNotContainsString('hidden-note', $body);
        $this->assertTrue($refused);
        $this->assertSame([], ActionsTable::$called);
    }

    public static function internals(): array
    {
        return [
            'resolve' => ['resolve', ['action_people']],
            'data' => ['data'],
            'columns' => ['columns'],
            'filters' => ['filters'],
            'summary' => ['summary'],
        ];
    }

    public function test_actions_still_work(): void
    {
        $table = Livewire::test(ActionsTable::class)->assertSee('Jane');

        $this->assertStringContainsString('hello from an action', $this->answer($table->call('greet')));
        $table->call('sortBy', 'name')->assertSet('sort', 'name')->assertSet('direction', 'asc');
        $table->call('changePerPage', 30)->assertSet('perPage', 30);
        $table->call('resetFilters')->assertSee('Jane');
    }

    /** @dataProvider values */
    #[\PHPUnit\Framework\Attributes\DataProvider('values')]
    public function test_the_column_search_box_shows_the_value_as_text($value, string $expected): void
    {
        request()->merge(['filter' => ['name' => $value]]);

        $this->assertStringContainsString('value="'.$expected.'" form=', TextHeader::make('name')->render());
    }

    public static function values(): array
    {
        return [
            'plain' => ['Budi', 'Budi'],
            'markup' => ['a "b" <i>', 'a &quot;b&quot; &lt;i&gt;'],
            'list' => [['x' => 'y'], ''],
        ];
    }

    private function answer($table): string
    {
        // Livewire 2 keeps the answer in the payload, Livewire 3 in the effects.
        $effects = isset($table->payload) ? $table->payload['effects'] : $table->effects;

        return (string) json_encode($effects['returns'] ?? []);
    }
}
