<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\SemanticForm;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravolt\SemanticForm\DbProxy;
use Laravolt\SemanticForm\Elements\DropdownDB;
use Laravolt\Tests\AppTestCase;

class DropdownDependencyTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->post('laravolt/api/dropdown', DbProxy::class)->name('laravolt::api.dropdown');
        Route::middleware('web')->get('form', function () {
            $field = new DropdownDB('city');
            $field->query("select id, name from dropdown_cities where province = '%s' order by id")->dependency('province', request('value'));

            return $field->render();
        });
        Route::getRoutes()->refreshNameLookups();

        Schema::dropIfExists('dropdown_people');
        Schema::dropIfExists('dropdown_cities');
        Schema::create('dropdown_cities', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('province');
            $table->string('name');
        });

        DB::table('dropdown_cities')->insert([
            ['province' => 'Jabar', 'name' => 'Bandung'],
            ['province' => "D'Bali", 'name' => 'Denpasar'],
        ]);
    }

    public function test_the_old_parent_value_selects_the_options(): void
    {
        $this->withSession(['_old_input' => ['province' => 'Jabar']])->get('form')
            ->assertOk()->assertSee('Bandung')->assertDontSee('Denpasar');
    }

    public function test_quotes_in_the_old_parent_value_are_searched_as_text(): void
    {
        $this->withSession(['_old_input' => ['province' => "D'Bali"]])->get('form')
            ->assertOk()->assertSee('Denpasar')->assertDontSee('Bandung');
    }

    public function test_the_old_parent_value_stays_data(): void
    {
        $this->withSession(['_old_input' => ['province' => "x' or '1'='1"]])->get('form')
            ->assertOk()->assertDontSee('Bandung')->assertDontSee('Denpasar');
    }
}
