<?php

declare(strict_types=1);

namespace Laravolt\Support\Mixin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;

class QueryBuilderMixin
{
    public function firstOrFail()
    {
        return function () {
            $result = $this->first();
            if (! $result) {
                abort(404);
            }

            return $result;
        };
    }

    public function whereLike()
    {
        return function ($attributes, ?string $searchTerm) {
            if ($searchTerm) {
                $searchTerm = strtolower($searchTerm);
                $this->where(function (Builder $query) use ($attributes, $searchTerm) {
                    foreach (Arr::wrap($attributes) as $column) {
                        $query->orWhereRaw(sprintf('LOWER(%s) LIKE ?', $column), ["%$searchTerm%"]);
                    }
                });
            }

            return $this;
        };
    }

    /**
     * Filter names come from the request, so only the listed columns are used.
     * An Eloquent query without a list uses the visible columns of the model.
     */
    public function autoFilter()
    {
        return function ($columns = null) {
            $columns = is_array($columns) ? $columns : [];

            foreach (Arr::wrap(request('filter', [])) as $column => $value) {
                if (is_scalar($value) && $value && in_array((string) $column, $columns, true)) {
                    $this->whereLike($column, $value);
                }
            }

            return $this;
        };
    }

    /**
     * The sort name comes from the request, so only the listed columns are used.
     * An Eloquent query without a list uses the visible columns of the model.
     */
    public function autoSort()
    {
        return function ($sortByKey = 'sort', $sortDirectionKey = 'direction', $columns = null) {
            $column = is_string($sortByKey) ? request()->input($sortByKey) : null;

            if (is_string($column) && in_array($column, is_array($columns) ? $columns : [], true)) {
                $this->orderBy($column, request()->input($sortDirectionKey, 'asc'));
            }

            return $this;
        };
    }
}
