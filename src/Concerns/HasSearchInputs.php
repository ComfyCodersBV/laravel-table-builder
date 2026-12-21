<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use TranquilTools\TableBuilder\Components\Filter;
use TranquilTools\TableBuilder\Components\SearchInput;
use TranquilTools\TableBuilder\Search\ParsedSearch;
use TranquilTools\TableBuilder\Search\SearchSyntaxResolver;
use TranquilTools\TableBuilder\Support\TableTranslations;
use TranquilTools\TableBuilder\TableBuilder;

trait HasSearchInputs
{
    protected Collection $searchInputs;

    protected static bool|string $defaultGlobalSearch = false;

    public const SEARCH_PLACEMENTS = ['inline', 'above'];

    protected string $searchPlacement = 'inline';

    private ?string $resolvedSearchKey = null;

    private ?ParsedSearch $resolvedSearch = null;

    protected static string $defaultSearchPlacement = 'inline';

    private static function normalizeSearchColumnsWithMethod(array $keys): array
    {
        return Collection::make($keys)->mapWithKeys(function ($value, $key) {
            if (is_numeric($key)) {
                return [$value => null];
            }

            return [$key => $value];
        })->all();
    }

    public function searchInput(
        array|string $key,
        ?string $label = null,
        ?string $defaultValue = null,
        array $columns = [],
        ?callable $normalize = null,
    ): self {
        if (empty($columns)) {
            $columns = Arr::sort(Arr::wrap($key));
        }

        if (is_array($key)) {
            $key = Str::slug(implode(' ', $columns));
        }

        $columns = self::normalizeSearchColumnsWithMethod($columns);

        $this->searchInputs = $this->searchInputs->reject(function (SearchInput $searchInput) use ($key) {
            return $searchInput->key === $key;
        })->push(new SearchInput(
            key: $key,
            columns: $columns,
            label: $label ?: Str::headline($key),
            value: $defaultValue,
            normalize: is_null($normalize) ? null : Closure::fromCallable($normalize),
        ))->values();

        return $this;
    }

    public function searchInputs(?string $key = null): Collection|SearchInput|null
    {
        $filters = $this->query('filter', []);

        $searchInputs = $this->searchInputs->map->clone()->keyBy->key;

        if (! empty($filters)) {
            // Apply the input value from the request query.
            $searchInputs->each(function (SearchInput $searchInput) use ($filters) {
                if (array_key_exists($searchInput->key, $filters)) {
                    $searchInput->value = $filters[$searchInput->key];
                }
            });
        }

        return $key ? $searchInputs->get($key) : $searchInputs;
    }

    public function hasSearchFiltersEnabled(): bool
    {
        return $this->searchInputs()->filter->value->isNotEmpty();
    }

    public function hasToggleableSearchInputs(): bool
    {
        return $this->searchInputs
            ->reject(fn (SearchInput $searchInput) => $searchInput->key === TableBuilder::GLOBAL_SEARCH_KEY)
            ->isNotEmpty();
    }

    public static function defaultGlobalSearch(bool|string $label = 'Search')
    {
        static::$defaultGlobalSearch = $label !== false
            ? trans($label).'...'
            : false;
    }

    public static function defaultSearchPlacement(string $placement): void
    {
        static::$defaultSearchPlacement = self::validSearchPlacement($placement);
    }

    public function searchPlacement(string $placement): self
    {
        $this->searchPlacement = self::validSearchPlacement($placement);

        return $this;
    }

    private static function validSearchPlacement(string $placement): string
    {
        if (! in_array($placement, self::SEARCH_PLACEMENTS, true)) {
            throw new InvalidArgumentException("Unknown search placement [{$placement}].");
        }

        return $placement;
    }

    public function withGlobalSearch(?string $label = null, array $columns = [], ?callable $normalize = null, bool $syntax = false): self
    {
        $this->searchInput(
            key: TableBuilder::GLOBAL_SEARCH_KEY,
            label: $label ?: TableTranslations::get('search').'...',
            columns: $columns,
            normalize: $normalize,
        );

        $this->searchInputs->firstWhere('key', TableBuilder::GLOBAL_SEARCH_KEY)->syntax = $syntax;

        return $this;
    }

    public function parsedSearch(): ?ParsedSearch
    {
        $searchInput = $this->searchInputs(TableBuilder::GLOBAL_SEARCH_KEY);

        if (! $searchInput instanceof SearchInput || ! $searchInput->syntax || blank($searchInput->value)) {
            return null;
        }

        $term = (string) $searchInput->value;
        $cacheKey = sprintf('%s|%s', $this->filters->map(fn (Filter $filter): int => spl_object_id($filter))->implode(','), $term);

        if ($this->resolvedSearchKey !== $cacheKey || is_null($this->resolvedSearch)) {
            $this->resolvedSearch = (new SearchSyntaxResolver($this->filters))->resolve($term);
            $this->resolvedSearchKey = $cacheKey;
        }

        return $this->resolvedSearch;
    }

    /**
     * @return array{keys: list<array{key: string, label: string, type: string, options: list<array{value: string, label: string}>}>, notices: list<array{token: string, message: string}>}|null
     */
    public function searchSyntaxPayload(): ?array
    {
        $searchInput = $this->searchInputs->firstWhere('key', TableBuilder::GLOBAL_SEARCH_KEY);

        if (! $searchInput instanceof SearchInput || ! $searchInput->syntax) {
            return null;
        }

        $keys = [];

        foreach ((new SearchSyntaxResolver($this->filters))->filters() as $filter) {
            $keys[] = [
                'key' => (string) $filter->syntaxKey(),
                'label' => $filter->label,
                'type' => self::syntaxType($filter),
                'options' => self::syntaxOptions($filter),
            ];
        }

        return [
            'keys' => $keys,
            'notices' => $this->parsedSearch()->notices ?? [],
        ];
    }

    private static function syntaxType(Filter $filter): string
    {
        if ($filter->isDateFilter()) {
            return 'date';
        }

        if ($filter->toggle) {
            return 'toggle';
        }

        if ($filter->type === 'select' && $filter->options === []) {
            return 'text';
        }

        return $filter->type;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function syntaxOptions(Filter $filter): array
    {
        $options = [];

        foreach ($filter->options as $value => $label) {
            $options[] = [
                'value' => (string) $value,
                'label' => (string) $label,
            ];
        }

        return $options;
    }

    protected function searchTerm(SearchInput $searchInput): string
    {
        if (! $searchInput->syntax) {
            return (string) $searchInput->normalizedValue();
        }

        $parsed = $this->parsedSearch();

        return $searchInput->normalizeTerm(is_null($parsed) ? '' : $parsed->freeText);
    }

    public function withoutGlobalSearch(): self
    {
        $this->searchInputs = $this->searchInputs->reject(
            fn (SearchInput $searchInput) => $searchInput->key === TableBuilder::GLOBAL_SEARCH_KEY
        )->values();

        return $this;
    }
}
