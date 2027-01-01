<?php

declare(strict_types=1);

use BladeUI\Icons\BladeIconsServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Kirschbaum\PowerJoins\PowerJoinsServiceProvider;
use Laravolt\AutoCrud\AutoCrudServiceProvider;
use Laravolt\Fields\Field;
use Laravolt\Platform\Models\User;
use Laravolt\Suitable\AutoSort;
use Laravolt\Suitable\ServiceProvider as SuitableServiceProvider;
use Laravolt\Support\SupportServiceProvider;
use Laravolt\Tests\PackageTest;

class PageAuthor extends Model
{
    public $timestamps = false;

    protected $table = 'page_authors';

    protected $guarded = [];
}

class PageAuthorWithDisplay extends PageAuthor
{
    public function display()
    {
        return $this->name === 'badge' ? new HtmlString('<b id="badge">ok</b>') : $this->name;
    }
}

class PagePost extends Model
{
    use AutoSort;

    public $timestamps = false;

    protected $table = 'page_posts';

    protected $guarded = [];

    protected $casts = ['tags' => 'array'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(PageAuthor::class, 'author_id');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(PageAuthorWithDisplay::class, 'author_id');
    }
}

abstract class ResourcePageTestCase extends PackageTest
{
    protected function getPackageProviders($app)
    {
        return [
            BladeIconsServiceProvider::class,
            ...parent::getPackageProviders($app),
            SupportServiceProvider::class,
            PowerJoinsServiceProvider::class,
            SuitableServiceProvider::class,
            AutoCrudServiceProvider::class,
        ];
    }
}

uses(ResourcePageTestCase::class, RefreshDatabase::class);

const PAGE_TEXT = 'a <i class="typed" onclick="x()">typed</i> text';

beforeEach(function () {
    config(['laravolt.ui.brand_image' => '<svg></svg>']);
    Schema::create('page_authors', function ($table) {
        $table->increments('id');
        $table->string('name');
    });
    Schema::create('page_posts', function ($table) {
        $table->increments('id');
        $table->text('title');
        $table->integer('author_id');
        $table->text('tags');
    });

    foreach (['my::profile.edit', 'my::password.edit', 'auth::logout', 'auth::login.show', 'login'] as $i => $name) {
        Route::get("page-route-{$i}", fn () => '')->name($name);
    }
    Route::getRoutes()->refreshNameLookups();
    Gate::before(fn () => true);

    $this->page = function (array $field, string $author = PAGE_TEXT) {
        PagePost::create([
            'title' => PAGE_TEXT,
            'author_id' => PageAuthor::create(['name' => $author])->id,
            'tags' => [PAGE_TEXT, 'plain'],
        ]);
        config(['laravolt.auto-crud-resources.posts' => [
            'label' => 'Posts', 'model' => PagePost::class, 'schema' => [$field + ['label' => 'Field']],
        ]]);

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret']);
        $response = $this->actingAs($admin)->get('/resource/posts')->assertOk();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());

        return new DOMXPath($dom);
    };
});

test('the list of a resource shows values as text', function (array $field) {
    $page = ($this->page)($field);

    expect($page->query('//td//i[@class="typed"]')->length)->toBe(0)
        ->and($page->query('//tbody')->item(0)->textContent)->toContain('onclick=');
})->with([
    'text' => [['name' => 'title', 'type' => Field::TEXT]],
    'relation' => [['name' => 'author', 'type' => Field::BELONGS_TO]],
    'relation with display()' => [['name' => 'writer', 'type' => Field::BELONGS_TO]],
    'checkbox group' => [['name' => 'tags', 'type' => Field::CHECKBOX_GROUP]],
]);

test('rich text is listed without its formatting', function () {
    $page = ($this->page)(['name' => 'title', 'type' => Field::REDACTOR]);

    expect($page->query('//td//i[@onclick]')->length)->toBe(0)
        ->and($page->query('//td//img')->length)->toBe(0);
});

test('display() can return HTML on purpose', function () {
    $page = ($this->page)(['name' => 'writer', 'type' => Field::BELONGS_TO], 'badge');

    expect($page->query('//td//b[@id="badge"]')->length)->toBe(1);
});
