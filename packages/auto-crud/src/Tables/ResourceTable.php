<?php

declare(strict_types=1);

namespace Laravolt\AutoCrud\Tables;

use Illuminate\Database\Eloquent\Model;
use Laravolt\AutoCrud\SchemaTransformer;
use Laravolt\Fields\Field;
use Laravolt\Suitable\Columns\BelongsTo;
use Laravolt\Suitable\Columns\Button;
use Laravolt\Suitable\Columns\MultipleValues;
use Laravolt\Suitable\Columns\Raw;
use Laravolt\Suitable\Columns\RestfulButton;
use Laravolt\Suitable\Columns\Text;
use Laravolt\Ui\TableView;

class ResourceTable extends TableView
{
    public array $resource;

    protected $fields;

    /**
     * The definition is set by the server; the browser cannot change it.
     */
    public function updatingResource(): void
    {
        abort(403);
    }

    public function data()
    {
        $transformer = new SchemaTransformer($this->resource);

        $this->fields = $transformer->getFieldsForIndex();

        /** @var Model $model */
        $model = app($this->resource['model']);
        $searchableFields = $this->fields
            ->reject(fn ($item) => $item['type'] === Field::BELONGS_TO && ! isset($item['searchable']))
            ->reject(function ($item) {
                return ($item['searchable'] ?? true) === false;
            })
            ->transform(function ($item) {
                if ($item['type'] === Field::BELONGS_TO) {
                    $item['name'] .= '.'.$item['searchable'];
                }

                return $item;
            })
            ->pluck('name')
            ->toArray();

        return $model->newQuery()
            ->whereLike($searchableFields, $this->search)
            ->autoSort($this->sortPayload())
            ->paginate();
    }

    public function columns(): array
    {
        $columns = $this->prepareColumns();
        if ($this->resource['restful_button']) {
            $columns = array_merge($columns, [$this->restfulButton()]);
        }

        return $columns;
    }

    protected function prepareColumns(): array
    {
        $columns = [];
        foreach ($this->fields as $field) {
            switch ($field['type']) {
                case Field::BELONGS_TO:
                    $column = BelongsTo::make($field['name'], $field['label'] ?? '-');
                    if (isset($field['sortable'])) {
                        $column->sortable($field['name'].'.'.$field['sortable']);
                    }

                    break;
                case Field::CHECKBOX_GROUP:
                    $column = MultipleValues::make($field['name'], $field['label'] ?? '-');
                    break;
                case Field::BUTTON:
                    $column = Button::make($field['name'] ?? '', $field['label'] ?? '-')
                        ->label($field['label'] ?? 'Button')
                        ->icon($field['icon'] ?? '');
                    break;
                case Field::RESTFUL_BUTTON:
                    $column = $this->restfulButton();
                    if (isset($field['only'])) {
                        $column->only($field['only']);
                    }
                    break;
                case Field::REDACTOR:
                    // Rich text is listed as plain text.
                    $column = Raw::make(
                        fn ($row) => e(strip_tags((string) data_get($row, $field['name']))),
                        $field['label'] ?? '-'
                    );
                    if ($field['sortable'] ?? true) {
                        $column->sortable($field['name']);
                    }
                    break;
                default:
                    $column = Text::make($field['name'], $field['label'] ?? '-');
                    if ($field['sortable'] ?? true) {
                        $column->sortable($field['name']);
                    }
            }
            $columns[] = $column;
        }

        return $columns;
    }

    protected function restfulButton()
    {
        return RestfulButton::make('auto-crud::resource')->routeParameters(['resource' => $this->resource['key']]);
    }
}
