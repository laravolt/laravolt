<?php

declare(strict_types=1);

namespace Laravolt\Suitable;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The names a list may be sorted by.
 *
 * A sort name comes from the request, so it is only used when the application
 * declared it: on a table column with sortable(), in $sortableColumns of the
 * model, or, without that property, as a visible column of the table or of a
 * relation whose method declares its return type.
 */
final class SortableColumns
{
    /** @var array<int, string> */
    private $names;

    /**
     * @param  array<int, string>  $names
     */
    public function __construct(array $names)
    {
        $this->names = $names;
    }

    public function has(string $name): bool
    {
        return in_array($name, $this->names, true);
    }

    public static function modelAllows(Model $model, string $name): bool
    {
        $path = explode('.', $name);
        $column = array_pop($path);

        foreach ($path as $relationName) {
            $relation = self::relation($model, $relationName);

            if ($relation === null) {
                return false;
            }

            $model = $relation->getRelated();
        }

        return in_array($column, self::visibleColumns($model), true);
    }

    private static function relation(Model $model, string $name): ?Relation
    {
        if (! self::declaresRelation($model, $name)) {
            return null;
        }

        $relation = $model->{$name}();

        return $relation instanceof Relation ? $relation : null;
    }

    private static function declaresRelation(Model $model, string $name): bool
    {
        if ($name === '') {
            return false;
        }

        if (! method_exists($model, $name)) {
            // Registered with resolveRelationUsing().
            return $model->isRelation($name);
        }

        $method = new ReflectionMethod($model, $name);
        $type = $method->getReturnType();

        return $method->getName() === $name
            && $method->isPublic()
            && ! $method->isStatic()
            && $method->getNumberOfRequiredParameters() === 0
            && $type instanceof ReflectionNamedType
            && is_a($type->getName(), Relation::class, true);
    }

    /**
     * Columns of the table that the model does not hide.
     *
     * @return array<int, string>
     */
    public static function visibleColumns(Model $model): array
    {
        $columns = $model->getConnection()->getSchemaBuilder()->getColumnListing($model->getTable());

        if ($model->getVisible() !== []) {
            $columns = array_intersect($columns, $model->getVisible());
        }

        return array_values(array_diff($columns, $model->getHidden()));
    }

    /**
     * The visible columns of the model behind a query.
     *
     * @return array<int, string>
     */
    public static function ofQuery(Builder $query): array
    {
        $from = $query->getQuery()->from;
        $model = $query->getModel();

        return self::qualified(is_string($from) ? $from : $model->getTable(), self::visibleColumns($model));
    }

    /**
     * The columns with and without the name, or alias, of their table.
     *
     * @param  array<int, string>  $columns
     * @return array<int, string>
     */
    public static function qualified(string $table, array $columns): array
    {
        $parts = preg_split('/\s+as\s+/i', $table);
        $name = end($parts);

        return array_merge($columns, array_map(fn ($column) => "$name.$column", $columns));
    }
}
