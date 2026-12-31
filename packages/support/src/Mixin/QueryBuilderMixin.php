<?php

declare(strict_types=1);

namespace Laravolt\Support\Mixin;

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

    /**
     * Filter names come from the request, so only the listed columns are used.
     * An Eloquent query without a list uses the visible columns of the model.
     */
    public function autoFilter()
    {
        return function ($columns = null) {
            $columns = is_array($columns) ? $columns : [];

            foreach (Arr::wrap(request('filter', [])) as $column => $value) {
                if (is_scalar($value) && mb_trim((string) $value) !== '' && in_array((string) $column, $columns, true)) {
                    // Laravel 12+ has its own Query\Builder::whereLike(), which does not add
                    // wildcards, so the substring search is written out here.
                    $this->whereRaw(
                        sprintf('LOWER(%s) LIKE ?', $this->getGrammar()->wrap($column)),
                        ['%'.mb_strtolower(mb_trim((string) $value)).'%']
                    );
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
