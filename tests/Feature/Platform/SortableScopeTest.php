<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravolt\Platform\Models\User;
use Laravolt\Support\Contracts\Sortable;
use Laravolt\Support\Traits\SortableTrait;

class ScopedTask extends Model implements Sortable
{
    use SortableTrait;

    public $timestamps = false;

    protected $table = 'scoped_tasks';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope('owner', fn (Builder $query) => $query->where('user_id', auth()->id()));
    }
}

beforeEach(function () {
    Schema::create('scoped_tasks', function (Blueprint $table): void {
        $table->increments('id');
        $table->unsignedInteger('user_id');
        $table->integer('order');
    });

    $this->member = User::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'x']);
    $this->other = User::create(['name' => 'B', 'email' => 'b@example.com', 'password' => 'x']);

    DB::table('scoped_tasks')->insert([
        ['id' => 1, 'user_id' => $this->member->id, 'order' => 1],
        ['id' => 2, 'user_id' => $this->member->id, 'order' => 2],
        ['id' => 3, 'user_id' => $this->other->id, 'order' => 1],
        ['id' => 4, 'user_id' => $this->other->id, 'order' => 2],
    ]);

    Route::middleware('auth')->post('scoped-tasks/sort', function () {
        ScopedTask::sort(request()->validate(['ids' => 'required|array', 'ids.*' => 'integer'])['ids']);

        return response()->noContent();
    });
});

afterEach(fn () => Schema::dropIfExists('scoped_tasks'));

test('a user sorts their own rows', function () {
    $this->actingAs($this->member)->postJson('scoped-tasks/sort', ['ids' => [2, 1]])->assertNoContent();

    expect(DB::table('scoped_tasks')->orderBy('id')->pluck('order', 'id')->all())
        ->toEqual([1 => 2, 2 => 1, 3 => 1, 4 => 2]);
});

test('sort respects the global scopes of the model', function () {
    $this->actingAs($this->member);
    expect(ScopedTask::find(3))->toBeNull();

    $this->postJson('scoped-tasks/sort', ['ids' => [4, 3]])->assertNoContent();

    expect(DB::table('scoped_tasks')->whereIn('id', [3, 4])->orderBy('id')->pluck('order', 'id')->all())
        ->toEqual([3 => 1, 4 => 2]);
});
