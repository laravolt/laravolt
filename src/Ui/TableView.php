<?php

declare(strict_types=1);

namespace Laravolt\Ui;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Laravolt\Suitable\Columns\Column;
use Laravolt\Suitable\Concerns\SourceResolver;
use Laravolt\Suitable\SortableColumns;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

abstract class TableView extends Component
{
    use SourceResolver {
        resolve as protected;
    }
    use WithPagination;

    /**
     * Public for the server and the views, but not actions for the browser.
     */
    public const INTERNAL_METHODS = ['data', 'columns', 'filters', 'summary', 'resolve'];

    private const DEFAULT_PER_PAGE = 15;

    public string $headerTitle = '';

    public bool $showSearchbox = true;

    public string $searchName = 'search';

    public ?string $searchPlaceholder = null;

    public int $searchDebounce = 300;

    #[Url(except: '')]
    public string $search = '';

    #[Url]
    public array $filters = [];

    #[Url(except: 1)]
    public int $page = 1;

    protected bool $showPerPage = true;

    protected string $title = '';

    protected mixed $data;

    protected $paginationView = 'laravolt::pagination.livewire.simple';

    protected array $perPageOptions = [5, 15, 30, 50, 100, 250];

    #[Url(except: self::DEFAULT_PER_PAGE)]
    public int $perPage = self::DEFAULT_PER_PAGE;

    #[Url(except: null)]
    public ?string $sort = null;

    #[Url]
    public ?string $direction = null;

    abstract public function data();

    abstract public function columns(): array;

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingFilters()
    {
        $this->resetPage();
    }

    public function updatedFilters()
    {
        $this->dispatch('updated-filters', $this->filters);
    }

    public function applyFilters()
    {
        $this->resetPage();
        $this->dispatch('filtersApplied', $this->filters);
    }

    public function resetFilters()
    {
        $this->filters = [];
    }

    public function changePerPage(int|string $perPage)
    {
        $this->perPage = (int) $perPage;
    }

    public function sortBy($column)
    {
        if ($this->sort !== $column) {
            $this->direction = null;
        }

        $this->sort = $column;
        $this->direction = match ($this->direction) {
            null, 'desc' => 'asc',
            'asc' => 'desc',
        };
    }

    public function summary(): string
    {
        if (! $this->data instanceof LengthAwarePaginator) {
            return '';
        }

        $from = (($this->data->currentPage() - 1) * $this->data->perPage()) + 1;
        $total = $this->data->total();

        if ($this->data->hasMorePages()) {
            $to = $from + $this->data->perPage() - 1;
        } else {
            $to = $total;
        }

        if ($total > 0) {
            return trans('suitable::pagination.summary', compact('from', 'to', 'total'));
        }

        return trans('suitable::pagination.empty');
    }

    public function render()
    {
        $this->data = $this->data();
        $filterClasses = collect($this->filters())->keyBy(fn ($item) => $item->key());
        foreach ($this->filters as $key => $value) {
            if ($filterClasses->has($key)) {
                $this->data = $filterClasses->get($key)->apply($this->data, $value);
            }
        }

        $this->data = $this->resolve($this->data);

        $perPageOptions = [];
        if ($this->data instanceof LengthAwarePaginator) {
            $this->paginationView = 'laravolt::pagination.livewire.default';
            if ($this->showPerPage) {
                $perPageOptions = array_unique(array_merge($this->perPageOptions, [$this->data->perPage()]));
                sort($perPageOptions);
            }
        }

        return view(
            'laravolt::ui-component.table-view.container',
            [
                'data' => $this->data,
                'columns' => $this->columns(),
                'filters' => $this->filters,
                'sort' => $this->sort,
                'direction' => $this->direction,
                'showPerPage' => $this->showPerPage,
                'perPageOptions' => $perPageOptions,
                'paginationView' => $this->paginationView,
            ]
        );
    }

    public function filters(): array
    {
        return [];
    }

    public function updatingPage()
    {
        if (empty(request()->input($this->searchName)) && ! empty($this->search)) {
            request()->merge([$this->searchName => $this->search]);
        }
    }

    protected function sortPayload()
    {
        return [
            'sort' => $this->sort,
            'direction' => $this->direction,
            'sortable' => new SortableColumns($this->declaredSortableColumns()),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function declaredSortableColumns(): array
    {
        if ($this->sort === null || $this->sort === '') {
            return [];
        }

        try {
            $columns = $this->columns();
        } catch (Throwable $e) {
            // columns() may need the data that is still being built.
            return [];
        }

        return collect($columns)
            ->filter(fn ($column) => $column instanceof Column && $column->isSortable())
            ->map(fn (Column $column) => (string) $column->getSortableColumn())
            ->values()
            ->all();
    }
}
