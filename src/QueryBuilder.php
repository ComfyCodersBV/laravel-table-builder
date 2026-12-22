<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Query\Builder as BaseQueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Kirschbaum\PowerJoins\EloquentJoins;
use LogicException;
use Spatie\QueryBuilder\QueryBuilder as SpatieQueryBuilder;
use TranquilTools\TableBuilder\Actions\ReorderRows;
use TranquilTools\TableBuilder\Actions\UpdateCell;
use TranquilTools\TableBuilder\Actions\UpdateCells;
use TranquilTools\TableBuilder\Components\Column;
use TranquilTools\TableBuilder\Components\Filter;
use TranquilTools\TableBuilder\Components\SearchInput;
use TranquilTools\TableBuilder\Exceptions\PowerJoinsException;
use TranquilTools\TableBuilder\Search\DateCondition;
use TranquilTools\TableBuilder\Search\NumberCondition;
use TranquilTools\TableBuilder\Search\ParsedSearch;
use TranquilTools\TableBuilder\Search\ResolvedToken;

class QueryBuilder extends TableBuilder
{
    private $paginateMethod;

    private $perPage;

    private bool $ignoreCase = true;

    protected bool $parseTerms = true;

    public function __construct(private BaseQueryBuilder|EloquentBuilder|SpatieQueryBuilder $builder, ?Request $request = null)
    {
        parent::__construct([], $request);
    }

    protected function shouldDeriveName(): bool
    {
        return ! $this->builder instanceof SpatieQueryBuilder;
    }

    protected function shouldFilterResourceInMemory(): bool
    {
        return false;
    }

    public function parseTerms(bool $state = true): self
    {
        $this->parseTerms = $state;

        return $this;
    }

    public function ignoreCase(bool $state = true): self
    {
        $this->ignoreCase = $state;

        return $this;
    }

    public function noPagination(): self
    {
        return $this->setPagination('', null);
    }

    private function setPagination(string $method, ?int $perPage = null): self
    {
        $this->paginateMethod = $method;

        $this->perPage = $perPage;

        return $this;
    }

    public function paginate($perPage = null): self
    {
        return $this->setPagination('paginate', $perPage);
    }

    public function simplePaginate($perPage = null): self
    {
        return $this->setPagination('simplePaginate', $perPage);
    }

    public function cursorPaginate($perPage = null): self
    {
        return $this->setPagination('cursorPaginate', $perPage);
    }

    public function parseTermsIntoCollection(string $terms): Collection
    {
        return Collection::make(str_getcsv($terms, ' ', '"', '\\'))
            ->reject(function ($term = null) {
                return is_null($term) || trim($term) === '';
            })
            ->values();
    }

    private function likeOperator(BaseQueryBuilder|EloquentBuilder $builder): string
    {
        if ($builder->getConnection() instanceof MySqlConnection) {
            return $this->ignoreCase ? 'LIKE' : 'LIKE BINARY';
        }

        if ($builder->getConnection() instanceof PostgresConnection) {
            return $this->ignoreCase ? 'ILIKE' : 'LIKE';
        }

        return 'LIKE';
    }

    private function orWhereTerm(BaseQueryBuilder|EloquentBuilder $builder, string $column, string $term, ?string $searchMethod = null): void
    {
        $searchMethod = $searchMethod ?: SearchInput::WILDCARD;

        if ($searchMethod === SearchInput::EXACT) {
            $builder->orWhere($column, '=', $term);

            return;
        }

        $escapedTerm = str_replace(
            [
                '!',
                '%',
                '_',
            ],
            [
                '!!',
                '!%',
                '!_',
            ],
            $term,
        );

        $pattern = match ($searchMethod) {
            SearchInput::WILDCARD => "%{$escapedTerm}%",
            SearchInput::WILDCARD_LEFT => "%{$escapedTerm}",
            SearchInput::WILDCARD_RIGHT => "{$escapedTerm}%",
            default => throw new InvalidArgumentException("Unknown search method [{$searchMethod}]."),
        };

        $builder->orWhereRaw(
            sprintf("%s %s ? ESCAPE '!'", $builder->getGrammar()->wrap($column), $this->likeOperator($builder)),
            [$pattern],
        );
    }

    private function applyConstraint(array $columns, string $terms)
    {
        $terms = $this->parseTerms
            ? $this->parseTermsIntoCollection($terms)
            : Collection::wrap($terms);

        // Start with a 'where' group, loop through all terms, and
        // add an 'orWhere' contraint for each column.
        $this->builder->where(function (BaseQueryBuilder|EloquentBuilder $builder) use ($columns, $terms) {
            $terms->each(function (string $term) use ($builder, $columns) {
                Collection::wrap($columns)->each(function (?string $searchMethod, string $column) use ($builder, $term) {
                    if (! $builder instanceof EloquentBuilder) {
                        $this->orWhereTerm($builder, $column, $term, $searchMethod);

                        return;
                    }

                    if (! Str::contains($column, '.')) {
                        // Not a relationship, but a column on the table.
                        $this->orWhereTerm($builder, $builder->qualifyColumn($column), $term, $searchMethod);

                        return;
                    }

                    // Split the column into the relationship name and the key on the relationship.
                    $relation = Str::beforeLast($column, '.');
                    $key = Str::afterLast($column, '.');

                    $builder->orWhereHas($relation, function (EloquentBuilder $relation) use ($key, $term, $searchMethod) {
                        $relation->where(fn (EloquentBuilder $constraint) => $this->orWhereTerm($constraint, $relation->qualifyColumn($key), $term, $searchMethod));
                    });
                });
            });
        });
    }

    private function applySorting(Column $column)
    {
        if (is_callable($column->sortable)) {
            return ($column->sortable)($this->builder, $column->sorted);
        }

        if (! $column->isNested()) {
            // Not a relationship, just a column on the table.
            return $this->builder->orderBy($column->key, $column->sorted);
        }

        $builder = $this->builder instanceof SpatieQueryBuilder
            ? $this->builder->getEloquentBuilder()
            : $this->builder;

        if (! class_exists(EloquentJoins::class) || ! $builder instanceof EloquentBuilder || ! EloquentBuilder::hasGlobalMacro('orderByLeftPowerJoins')) {
            throw new PowerJoinsException(
                "To order the query using a column from a relationship, please install the 'kirschbaum-development/eloquent-power-joins' package."
            );
        }

        return $builder->orderByLeftPowerJoins($column->key, $column->sorted);
    }

    private function applyFilters()
    {
        $ignoreCaseSetting = $this->ignoreCase;
        $parseTermsSetting = $this->parseTerms;

        $this->parseTerms(false);

        $this->filters()->filter->hasValue()->each(function (Filter $filter) {
            if (is_callable($filter->callback)) {
                $this->applyCallbackFilter($filter);

                return;
            }

            if ($filter->multiple) {
                $this->applyMultipleFilter($filter);

                return;
            }

            if ($filter->isDateFilter()) {
                $this->applyDateFilter($filter);

                return;
            }

            if ($filter->type === 'number') {
                $this->applyNumberFilter($filter);

                return;
            }

            $isTextFilter = $filter->type === 'text';

            $this->ignoreCase($isTextFilter);

            $this->applyConstraint(
                [$filter->key => $isTextFilter ? SearchInput::WILDCARD : SearchInput::EXACT],
                $filter->value
            );
        });

        $this->ignoreCase($ignoreCaseSetting);
        $this->parseTerms($parseTermsSetting);
    }

    private function applyCallbackFilter(Filter $filter): void
    {
        $callback = $filter->callback;

        if (! $filter->multiple) {
            $callback($this->builder, $filter->value);

            return;
        }

        $callback($this->builder, $filter->value, $filter->selectedValues());
    }

    private function applyMultipleFilter(Filter $filter): void
    {
        $values = $filter->selectedValues();

        $this->builder->where(function (BaseQueryBuilder|EloquentBuilder $builder) use ($filter, $values) {
            if (! $builder instanceof EloquentBuilder || ! Str::contains($filter->key, '.')) {
                $column = $builder instanceof EloquentBuilder ? $builder->qualifyColumn($filter->key) : $filter->key;

                $builder->whereIn($column, $values);

                return;
            }

            $builder->whereHas(
                Str::beforeLast($filter->key, '.'),
                fn (EloquentBuilder $relation) => $relation->whereIn($relation->qualifyColumn(Str::afterLast($filter->key, '.')), $values),
            );
        });
    }

    private function applyNumberFilter(Filter $filter): void
    {
        $column = $this->qualifiedColumn($filter->column ?: $filter->key);

        ['from' => $from, 'to' => $to] = $filter->numberRange();

        if (! is_null($from)) {
            $this->builder->where($column, '>=', $from);
        }

        if (! is_null($to)) {
            $this->builder->where($column, '<=', $to);
        }
    }

    private function applyDateFilter(Filter $filter): void
    {
        $column = $this->qualifiedColumn($filter->column ?: $filter->key);

        if ($this->isDateOnly($filter)) {
            $this->applyDateOnlyBounds($filter, $column);

            return;
        }

        if ($filter->usesDateTimeBounds()) {
            $this->applyDateTimeBounds($filter, $column);

            return;
        }

        ['from' => $from, 'to' => $to] = $filter->dateRange();

        if (! is_null($from)) {
            $this->builder->whereDate($column, '>=', $from);
        }

        if (! is_null($to)) {
            $this->builder->whereDate($column, '<=', $to);
        }
    }

    private function applyDateTimeBounds(Filter $filter, string $column): void
    {
        ['from' => $from, 'until' => $until] = $filter->dateTimeBounds();

        $comparesDates = is_null($filter->timezone);

        if (! is_null($until)) {
            $comparesDates && $until->isStartOfDay()
                ? $this->builder->whereDate($column, '<', $until->toDateString())
                : $this->builder->where($column, '<', $this->storedMoment($until));
        }

        if (is_null($from)) {
            return;
        }

        if (! is_null($filter->endColumn)) {
            $endColumn = $this->qualifiedColumn($filter->endColumn);

            $this->builder->where(fn ($query) => $query
                ->where($endColumn, '>', $this->storedMoment($from))
                ->orWhereNull($endColumn));

            return;
        }

        $comparesDates && $from->isStartOfDay()
            ? $this->builder->whereDate($column, '>=', $from->toDateString())
            : $this->builder->where($column, '>=', $this->storedMoment($from));
    }

    private function isDateOnly(Filter $filter): bool
    {
        if (! is_null($filter->dateOnly)) {
            return $filter->dateOnly;
        }

        $builder = $this->builder instanceof SpatieQueryBuilder
            ? $this->builder->getEloquentBuilder()
            : $this->builder;

        if (! $builder instanceof EloquentBuilder) {
            return false;
        }

        $model = $builder->getModel();

        $cast = $model->getCasts()[$this->unqualifiedColumn($filter->column ?: $filter->key, $model->getTable())] ?? null;

        if (! is_string($cast)) {
            return false;
        }

        return in_array(Str::before($cast, ':'), ['date', 'immutable_date'], true);
    }

    private function unqualifiedColumn(string $column, string $table): string
    {
        if (! Str::contains($column, '.')) {
            return $column;
        }

        return Str::beforeLast($column, '.') === $table
            ? Str::afterLast($column, '.')
            : $column;
    }

    private function applyDateOnlyBounds(Filter $filter, string $column): void
    {
        ['from' => $from, 'until' => $until] = $filter->dateTimeBounds();

        if (! is_null($until)) {
            $this->builder->where($column, '<', $until->startOfDay()->toDateString());
        }

        if (is_null($from)) {
            return;
        }

        $fromDate = $from->startOfDay()->toDateString();

        if (is_null($filter->endColumn)) {
            $this->builder->where($column, '>=', $fromDate);

            return;
        }

        $endColumn = $this->qualifiedColumn($filter->endColumn);

        $this->builder->where(fn ($query) => $query
            ->where($endColumn, '>=', $fromDate)
            ->orWhereNull($endColumn));
    }

    private function storedMoment(CarbonImmutable $moment): string
    {
        return $moment
            ->setTimezone((string) config('app.timezone', 'UTC'))
            ->format('Y-m-d H:i:s');
    }

    private function qualifiedColumn(string $column): string
    {
        if ($this->builder instanceof EloquentBuilder) {
            return $this->builder->qualifyColumn($column);
        }

        return $column;
    }

    private function applySearchInputs()
    {
        $this->searchInputs()->filter->value->each(function (SearchInput $searchInput) {
            if ($searchInput->syntax) {
                $this->applySearchTokens($this->parsedSearch());
            }

            $term = $this->searchTerm($searchInput);

            if ($searchInput->skipsTerm($term)) {
                return;
            }

            $this->applyConstraint($searchInput->columns, $term);
        });
    }

    private function applySearchTokens(?ParsedSearch $search): void
    {
        if (is_null($search)) {
            return;
        }

        $ignoreCaseSetting = $this->ignoreCase;
        $parseTermsSetting = $this->parseTerms;

        $this->parseTerms(false);

        try {
            foreach ($search->tokens as $token) {
                $this->applySearchToken($token);
            }
        } finally {
            $this->ignoreCase($ignoreCaseSetting);
            $this->parseTerms($parseTermsSetting);
        }
    }

    private function applySearchToken(ResolvedToken $token): void
    {
        if (is_callable($token->filter->callback)) {
            $this->applyCallbackToken($token);

            return;
        }

        $matchesAnyValue = function (BaseQueryBuilder|EloquentBuilder $query) use ($token): void {
            foreach ($token->values as $value) {
                $query->orWhere(fn (BaseQueryBuilder|EloquentBuilder $inner) => $this->onBuilder(
                    $inner,
                    fn () => $this->applyTokenValue($token->filter, $value),
                ));
            }
        };

        if (! $token->negated) {
            $this->builder->where($matchesAnyValue);

            return;
        }

        $column = $this->tokenColumn($token->filter);

        $this->builder->where(function (BaseQueryBuilder|EloquentBuilder $query) use ($matchesAnyValue, $column): void {
            $query->whereNot($matchesAnyValue);

            if (! is_null($column)) {
                $query->orWhereNull($column);
            }
        });
    }

    private function applyCallbackToken(ResolvedToken $token): void
    {
        $filter = $token->filter;

        if (is_callable($filter->applyUsing)) {
            $this->applyUsingToken($token);

            return;
        }

        $callback = $filter->callback;

        $matchesAnyValue = function (BaseQueryBuilder|EloquentBuilder $query) use ($filter, $callback, $token): void {
            if ($filter->multiple) {
                $callback($query, implode(',', $token->stringValues()), $token->stringValues());

                return;
            }

            foreach ($token->stringValues() as $value) {
                $query->orWhere(fn (BaseQueryBuilder|EloquentBuilder $inner) => $callback($inner, $value));
            }
        };

        if ($token->negated) {
            $this->builder->whereNot($matchesAnyValue);

            return;
        }

        $this->builder->where($matchesAnyValue);
    }

    private function applyUsingToken(ResolvedToken $token): void
    {
        $applyUsing = $token->filter->applyUsing;

        $this->builder->where(function (BaseQueryBuilder|EloquentBuilder $query) use ($applyUsing, $token): void {
            foreach ($token->stringValues() as $value) {
                if ($token->negated) {
                    $applyUsing($query, $value, true);

                    continue;
                }

                $query->orWhere(fn (BaseQueryBuilder|EloquentBuilder $inner) => $applyUsing($inner, $value, false));
            }
        });
    }

    private function applyTokenValue(Filter $filter, string|NumberCondition|DateCondition $value): void
    {
        if ($value instanceof NumberCondition) {
            $this->applyNumberCondition($filter, $value);

            return;
        }

        if ($value instanceof DateCondition) {
            $range = $filter->clone();
            $range->type = 'date_range';
            $range->presets = [];
            $range->value = $value->toFilterValue();

            $this->applyDateFilter($range);

            return;
        }

        $isTextFilter = $filter->type === 'text';

        $this->ignoreCase($isTextFilter);

        $this->applyConstraint(
            [$filter->key => $isTextFilter ? SearchInput::WILDCARD : SearchInput::EXACT],
            $value,
        );
    }

    private function applyNumberCondition(Filter $filter, NumberCondition $condition): void
    {
        $column = $this->qualifiedColumn($filter->column ?: $filter->key);

        if (! is_null($condition->from)) {
            $this->builder->where($column, $condition->fromInclusive ? '>=' : '>', $condition->from);
        }

        if (! is_null($condition->to)) {
            $this->builder->where($column, $condition->toInclusive ? '<=' : '<', $condition->to);
        }
    }

    private function tokenColumn(Filter $filter): ?string
    {
        if ($filter->type === 'number' || $filter->isDateFilter()) {
            return $this->qualifiedColumn($filter->column ?: $filter->key);
        }

        if ($this->builder instanceof EloquentBuilder && Str::contains($filter->key, '.')) {
            return null;
        }

        return $this->qualifiedColumn($filter->key);
    }

    private function onBuilder(BaseQueryBuilder|EloquentBuilder $builder, callable $apply): void
    {
        $original = $this->builder;
        $this->builder = $builder;

        try {
            $apply();
        } finally {
            $this->builder = $original;
        }
    }

    private function applySortingAndEagerLoading(): void
    {
        $this->applyEagerLoading();

        $anySorted = false;

        $this->columns()->each(function (Column $column) use (&$anySorted) {
            if ($column->sorted) {
                $this->applySorting($column);
                $anySorted = true;
            }
        });

        if (! $anySorted && $this->defaultSort !== '') {
            $key = ltrim($this->defaultSort, '-');
            $direction = str_starts_with($this->defaultSort, '-') ? 'desc' : 'asc';
            $this->builder->orderBy($key, $direction);
        }
    }

    private function applyEagerLoading(): void
    {
        $this->columns()
            ->filter(fn (Column $column) => $column->isNested())
            ->each(fn (Column $column) => $this->builder->with($column->relationshipName()));
    }

    public function filteredQuery(?Request $request = null): BaseQueryBuilder|EloquentBuilder|SpatieQueryBuilder
    {
        return $this->derivedQuery($request, function () {
            $this->applyFilters();
            $this->applySearchInputs();
            $this->applySortingAndEagerLoading();
        });
    }

    private function derivedQuery(?Request $request, callable $apply): BaseQueryBuilder|EloquentBuilder|SpatieQueryBuilder
    {
        $originalBuilder = $this->builder;
        $originalRequest = $this->request;

        $this->builder = $this->derivedBuilder($request);
        $this->request = $request ?? $originalRequest;

        try {
            if (! $this->builder instanceof SpatieQueryBuilder) {
                $apply();
            }

            return $this->builder;
        } finally {
            $this->builder = $originalBuilder;
            $this->request = $originalRequest;
        }
    }

    private function derivedBuilder(?Request $request): BaseQueryBuilder|EloquentBuilder|SpatieQueryBuilder
    {
        if (! $this->builder instanceof SpatieQueryBuilder || is_null($request) || $request === $this->request || is_null($this->configurator)) {
            return clone $this->builder;
        }

        $rebuilt = $this->resolveWithRequest($request, fn () => $this->configurator->for());

        return $rebuilt instanceof SpatieQueryBuilder ? $rebuilt : clone $this->builder;
    }

    private function resolveWithRequest(Request $request, callable $resolve): mixed
    {
        $current = app('request');

        app()->instance('request', $request);

        try {
            return $resolve();
        } finally {
            app()->instance('request', $current);
        }
    }

    protected function exportItems(?Request $request): iterable
    {
        $query = $this->filteredQuery($request);

        if ($query instanceof BaseQueryBuilder) {
            return $query->cursor();
        }

        $eloquent = $query instanceof SpatieQueryBuilder ? $query->getEloquentBuilder() : $query;

        return $eloquent
            ->orderBy($eloquent->getModel()->getQualifiedKeyName())
            ->lazy(max(1, (int) config('table-builder.export.chunk_size', 1000)));
    }

    protected function totalsQuery(): BaseQueryBuilder|EloquentBuilder|SpatieQueryBuilder
    {
        return $this->filteredQuery();
    }

    private function loadResults(BaseQueryBuilder|EloquentBuilder|SpatieQueryBuilder $query): void
    {
        if (! $this->paginateMethod) {
            $this->resource = $query->get();

            return;
        }

        // The 'perPage' value is taken from the request query
        // string, or from the configured parameter, or it's
        // the first from the 'perPage' selector options.
        $defaultPerPage = $this->perPage ?: static::getDefaultPerPage();

        $perPage = (int) $this->query('perPage', $defaultPerPage);

        if (! in_array($perPage, $this->perPageOptions, true)) {
            $perPage = $defaultPerPage;
        }

        if (! in_array($perPage, $this->perPageOptions, true)) {
            $this->perPageOptions[] = $perPage;
        }

        sort($this->perPageOptions);

        $pageName = $this->queryKey('page');

        $this->resource = $query->{$this->paginateMethod}($perPage, ['*'], $pageName)->withQueryString();
    }

    public function addCurrentPerPageValueToOptions(): void
    {
        if ($this->perPage && ! in_array($this->perPage, $this->perPageOptions)) {
            $this->perPageOptions[] = $this->perPage;
        }
    }

    public function loadResource(): static
    {
        if ($this->resourceLoaded) {
            return $this;
        }

        if (! $this->builder instanceof SpatieQueryBuilder) {
            $this->addCurrentPerPageValueToOptions();
        }

        $this->loadResults($this->filteredQuery());

        return parent::loadResource();
    }

    public function moveRow(int|string $id, int|string $toId): void
    {
        if (! $this->isReorderable()) {
            throw new LogicException('Call reorderable() on the table before moving rows.');
        }

        if ($this->builder instanceof SpatieQueryBuilder) {
            throw new LogicException('Rows of a Spatie query builder table cannot be reordered.');
        }

        $query = clone $this->builder;

        $defaultSortColumn = ltrim($this->defaultSort, '-');

        if ($defaultSortColumn !== '' && $defaultSortColumn !== $this->reorderColumn) {
            $query->orderBy($defaultSortColumn, str_starts_with($this->defaultSort, '-') ? 'desc' : 'asc');
        }

        app(ReorderRows::class)($query, $this->reorderColumn, $this->reorderKeyName(), $id, $toId);
    }

    protected function supportsInlineEditing(): bool
    {
        return true;
    }

    /**
     * @return array{value: mixed, display: mixed, editable: bool}
     */
    public function updateCell(int|string $id, string $column, mixed $value): array
    {
        $editableColumn = $this->requireEditableColumn($column);

        $row = app(UpdateCell::class)($this->editScope([$id]), $editableColumn, $this->rowKeyName(), $id, $value);

        return $this->cellResult($editableColumn, $row);
    }

    /**
     * @param  array<int, array{id: int|string, column: string, value: mixed}>  $changes
     * @return array<int, array{id: int|string, column: string, value: mixed, display: mixed, editable: bool}>
     */
    public function updateCells(array $changes): array
    {
        $changes = array_values(array_map(fn (array $change): array => [
            'id' => $change['id'],
            'column' => $this->requireEditableColumn($change['column']),
            'value' => $change['value'],
        ], $changes));

        $rows = app(UpdateCells::class)($this->editScope(array_column($changes, 'id')), $this->rowKeyName(), $changes);

        return array_map(fn (array $change, mixed $row): array => [
            'id' => $change['id'],
            'column' => $change['column']->key,
            ...$this->cellResult($change['column'], $row),
        ], $changes, $rows);
    }

    private function requireEditableColumn(string $column): Column
    {
        $editableColumn = $this->editableColumn($column);

        if (is_null($editableColumn)) {
            throw new InvalidArgumentException("The column [{$column}] is not editable.");
        }

        return $editableColumn;
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    private function editScope(array $ids): BaseQueryBuilder|EloquentBuilder|SpatieQueryBuilder
    {
        return $this->derivedQuery($this->unfilteredRequest($ids), function () {
            $this->applyEagerLoading();
        });
    }

    /**
     * @return array{value: mixed, display: mixed, editable: bool}
     */
    private function cellResult(Column $column, mixed $row): array
    {
        $transformed = $this->transformItem($row);

        $editable = $transformed['__editable'] ?? [];

        return [
            'value' => $column->getDataFromItem($row),
            'display' => data_get($transformed, $column->key),
            'editable' => array_key_exists($column->key, $editable),
        ];
    }

    public function rowKeyName(): string
    {
        if ($this->primaryKey) {
            return $this->primaryKey;
        }

        $eloquent = $this->eloquentBuilder($this->builder);

        return is_null($eloquent) ? 'id' : $eloquent->getModel()->getKeyName();
    }

    private function eloquentBuilder(BaseQueryBuilder|EloquentBuilder|SpatieQueryBuilder $query): ?EloquentBuilder
    {
        if ($query instanceof SpatieQueryBuilder) {
            return $query->getEloquentBuilder();
        }

        return $query instanceof EloquentBuilder ? $query : null;
    }

    public function performBulkAction(callable $action, array $ids)
    {
        $query = $this->bulkActionQuery($ids);

        $each = function (Collection $results) use ($action) {
            $results->each($action);
        };

        $eloquent = $this->eloquentBuilder($query);

        if (is_null($eloquent)) {
            $query->reorder()->chunkById(1000, $each, $this->rowKeyName());

            return;
        }

        $eloquent->reorder()->chunkById(1000, $each);
    }

    private function bulkActionQuery(array $ids): BaseQueryBuilder|EloquentBuilder|SpatieQueryBuilder
    {
        $query = $this->derivedQuery($this->unfilteredRequest($ids), function () use ($ids) {
            $this->applyEagerLoading();

            if ($ids === ['*']) {
                $this->applyFilters();
                $this->applySearchInputs();
            }
        });

        if ($ids === ['*']) {
            return $query;
        }

        $eloquent = $this->eloquentBuilder($query);

        if (is_null($eloquent)) {
            return $query->whereIn($this->rowKeyName(), $ids);
        }

        if ($this->rowKeyName() === $eloquent->getModel()->getKeyName()) {
            return $query->whereKey($ids);
        }

        return $query->whereIn($eloquent->qualifyColumn($this->rowKeyName()), $ids);
    }

    private function unfilteredRequest(array $ids): ?Request
    {
        if ($ids === ['*'] || ! $this->builder instanceof SpatieQueryBuilder) {
            return null;
        }

        $filterKeys = array_unique([
            $this->queryKey('filter'),
            (string) config('query-builder.parameters.filter', 'filter'),
        ]);

        return $this->request->duplicate(Arr::except($this->request->query->all(), $filterKeys));
    }
}
