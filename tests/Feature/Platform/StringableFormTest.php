<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Casts\AsStringable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Laravolt\SemanticForm\ServiceProvider as FormServiceProvider;

class StringableProfile extends Model
{
    protected $table = 'stringable_profiles';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['name' => AsStringable::class, 'bio' => AsStringable::class];
}

function stringableDom(string $html): DOMXPath
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');

    return new DOMXPath($dom);
}

beforeEach(function () {
    $this->app->register(FormServiceProvider::class);

    Schema::create('stringable_profiles', function (Blueprint $table) {
        $table->increments('id');
        $table->text('name');
        $table->text('bio');
    });
    Route::middleware('web')->post('stringable-profile', function (Request $request) {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'bio' => ['required', 'string', 'max:255'],
        ]);

        return ['id' => StringableProfile::create($data)->getKey()];
    });
    Route::middleware('web')->get('stringable-admin/profile/{id}', function (int $id) {
        return Blade::render(<<<'BLADE'
            {!! form()->bind($profile)->put('/stringable-admin/profile') !!}
            {!! form()->text('name')->label('Name') !!}
            {!! form()->textarea('bio')->label('Bio') !!}
            {!! form()->select('manager', $options)->label('Manager') !!}
            {!! form()->close() !!}
            BLADE, [
            'profile' => StringableProfile::findOrFail($id),
            'options' => StringableProfile::all()->mapWithKeys(fn ($p) => [$p->id => $p->name]),
        ]);
    });
});

it('shows Stringable values as text', function () {
    $name = '"><b title="1">';
    $bio = '</textarea><b title="2">';

    $id = $this->post('stringable-profile', ['name' => $name, 'bio' => $bio])->assertOk()->json('id');
    $html = $this->get("stringable-admin/profile/{$id}")->assertOk()->getContent();
    $dom = stringableDom($html);

    expect($html)->not->toContain('<b title');
    expect($dom->query('//b')->length)->toBe(0);
    expect($dom->query('//input[@name="name"]')->item(0)->getAttribute('value'))->toBe($name);
    expect($dom->query('//textarea[@name="bio"]')->item(0)->textContent)->toBe($bio);
    expect($dom->query('//select[@name="manager"]/option')->item(0)->textContent)->toBe($name);
});

it('keeps an HtmlString as HTML', function () {
    expect((string) form()->label(new HtmlString('<b>Name</b>')))->toContain('<b>Name</b>');
});
