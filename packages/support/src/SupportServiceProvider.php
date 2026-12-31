<?php

declare(strict_types=1);

namespace Laravolt\Support;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravolt\Suitable\SortableColumns;
use Laravolt\Support\Mixin\QueryBuilderMixin;
use Laravolt\Support\Mixin\StrMixin;

class SupportServiceProvider extends ServiceProvider
{
    public function register() {}

    public function boot()
    {
        $this->registerMacro();
    }

    protected function registerMacro()
    {
        Builder::mixin(new QueryBuilderMixin);
        Str::mixin(new StrMixin);

        // Macros win over scopes, so a model with its own scope keeps using that.
        EloquentBuilder::macro('autoFilter', function (...$arguments) {
            if ($this->hasNamedScope('autoFilter')) {
                return $this->callNamedScope('autoFilter', $arguments);
            }

            if (request('filter')) {
                $columns = is_array($arguments[0] ?? null) ? $arguments[0] : SortableColumns::ofQuery($this);
                $this->getQuery()->autoFilter($columns);
            }

            return $this;
        });

        EloquentBuilder::macro('autoSort', function (...$arguments) {
            if ($this->hasNamedScope('autoSort')) {
                return $this->callNamedScope('autoSort', $arguments);
            }

            $sortByKey = $arguments[0] ?? 'sort';

            if (is_string($sortByKey) && request()->input($sortByKey)) {
                $columns = is_array($arguments[2] ?? null) ? $arguments[2] : SortableColumns::ofQuery($this);
                $this->getQuery()->autoSort($sortByKey, $arguments[1] ?? 'direction', $columns);
            }

            return $this;
        });

        EloquentBuilder::macro('whereLike', function ($attributes, ?string $searchTerm) {
            if ($searchTerm === null || mb_trim($searchTerm) === '') {
                return $this;
            }

            $searchTerm = mb_strtolower(mb_trim($searchTerm));
            $this->where(function (EloquentBuilder $query) use ($attributes, $searchTerm) {
                foreach (Arr::wrap($attributes) as $attribute) {
                    $query->when(
                        Str::contains($attribute, '.'),
                        function (EloquentBuilder $query) use ($attribute, $searchTerm) {
                            [$relationName, $relationAttribute] = explode('.', $attribute);

                            $query->orWhereHas(
                                $relationName,
                                function (EloquentBuilder $query) use ($relationAttribute, $searchTerm) {
                                    $query->whereRaw(
                                        sprintf('LOWER(%s) LIKE ?', $query->getQuery()->getGrammar()->wrap($relationAttribute)),
                                        ["%$searchTerm%"]
                                    );
                                }
                            );
                        },
                        function (EloquentBuilder $query) use ($attribute, $searchTerm) {
                            $table = $query->getModel()->getTable();
                            if (Str::contains($attribute, '->')) {
                                $query->orWhere($attribute, 'ilike', "%$searchTerm%");
                            } else {
                                $query->orWhereRaw(
                                    sprintf('LOWER(%s.%s) LIKE ?', $query->getQuery()->getGrammar()->wrap($table), $query->getQuery()->getGrammar()->wrap($attribute)),
                                    ["%$searchTerm%"]
                                );
                            }
                        }
                    );
                }
            });

            return $this;
        });
    }
}
