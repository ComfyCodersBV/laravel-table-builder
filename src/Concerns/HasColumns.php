<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use TranquilTools\TableBuilder\Components\Column;
use TranquilTools\TableBuilder\Components\Editable;

trait HasColumns
{
    protected Collection $columns;

    protected static bool $defaultHighlightFirstColumn = false;

    protected static bool $defaultColumnCanBeHidden = true;

    protected bool $columnToggle = true;

    public static function defaultColumnCanBeHidden(bool $state = true)
    {
        static::$defaultColumnCanBeHidden = $state;
    }

    public static function defaultHighlightFirstColumn(bool $state = true)
    {
        static::$defaultHighlightFirstColumn = $state;
    }

    public function column(
        ?string $key = null,
        ?string $label = null,
        ?bool $canBeHidden = null,
        bool $hidden = false,
        bool|Closure $sortable = false,
        bool|string $searchable = false,
        ?bool $highlight = null,
        array|string|null $classes = null,
        ?callable $as = null,
        string $alignment = 'left',
        bool $clickable = true,
        bool $boolean = false,
        ?callable $exportAs = null,
        bool $export = true,
        array|string|null $headerClasses = null,
        ?string $hideBelow = null,
        ?callable $normalizeSearch = null,
        ?callable $url = null,
        ?Editable $editable = null,
    ): self {
        $key = $key !== null ? $key : Str::kebab($label);
        $label = $label !== null ? $label : Str::headline(str_replace('.', ' ', $key));

        if (! is_null($editable) && Str::contains($key, '.') && ! $editable->hasSaveCallback()) {
            throw new InvalidArgumentException("The editable column [{$key}] is on a relationship, so it needs saveUsing() to store its value.");
        }

        $highlight = is_bool($highlight)
            ? $highlight
            : ($this->columns->isEmpty() ? static::$defaultHighlightFirstColumn : false);

        $canBeHidden = is_bool($canBeHidden)
            ? $canBeHidden
            : static::$defaultColumnCanBeHidden;

        $this->columns = $this->columns->reject(function (Column $column) use ($key) {
            return $column->key === $key;
        })->push(new Column(
            key: $key,
            label: $label,
            canBeHidden: $canBeHidden,
            hidden: $hidden,
            sortable: $sortable,
            sorted: false,
            highlight: $highlight,
            classes: $classes,
            as: $as,
            alignment: $alignment,
            clickable: $clickable,
            boolean: $boolean,
            exportAs: is_null($exportAs) ? null : Closure::fromCallable($exportAs),
            export: $export,
            headerClasses: $headerClasses,
            hideBelow: $hideBelow,
            url: is_null($url) ? null : Closure::fromCallable($url),
            editable: $editable,
        ))->values();

        if (! $searchable) {
            return $this;
        }

        return $this->searchInput(
            key: $key,
            label: $label,
            normalize: $normalizeSearch,
        );
    }

    /**
     * @return array<int, array<string, string>>
     */
    protected function resolveColumnLinks(Collection $items): array
    {
        $linkedColumns = $this->columns->filter(fn (Column $column): bool => $column->hasUrl());

        if ($linkedColumns->isEmpty()) {
            return [];
        }

        return $items
            ->map(fn (mixed $item): array => $linkedColumns
                ->mapWithKeys(fn (Column $column): array => [
                    $column->key => $column->urlFor($item),
                ])
                ->filter()
                ->all())
            ->values()
            ->all();
    }

    private function appliedSort(): string
    {
        $sort = $this->query('sort', $this->defaultSort);

        if (! is_string($sort) || $sort === $this->defaultSort) {
            return $this->defaultSort;
        }

        $key = str_starts_with($sort, '-') ? substr($sort, 1) : $sort;

        $isSortable = $this->columns->contains(
            fn (Column $column) => $column->key === $key && $column->sortable !== false,
        );

        return $isSortable ? $sort : $this->defaultSort;
    }

    public function columns(): Collection
    {
        $sort = $this->appliedSort();

        return $this->columns->map(function (Column $column) use ($sort) {
            $cloned = $column->clone();

            $sorted = false;

            if ($sort === $column->key) {
                $sorted = 'asc';
            } elseif ($sort === "-{$column->key}") {
                $sorted = 'desc';
            }

            $cloned->sorted = $sorted;

            $queryColumns = $this->query('columns', []);

            if (! empty($queryColumns) && $column->canBeHidden) {
                $cloned->hidden = ! in_array($column->key, $queryColumns);
            }

            return $cloned;
        });
    }

    public function defaultVisibleToggleableColumns(): array
    {
        return $this->columns
            ->filter(fn (Column $column) => ! $column->canBeHidden || ! $column->hidden)
            ->map->key
            ->sort()
            ->values()
            ->all();
    }

    public function hasToggleableColumns(): bool
    {
        return $this->columns
            ->filter(fn (Column $column) => $column->canBeHidden)
            ->isNotEmpty();
    }

    public function columnToggle(bool $enabled = true): self
    {
        $this->columnToggle = $enabled;

        return $this;
    }

    public function withoutColumnToggle(): self
    {
        return $this->columnToggle(false);
    }

    public function showsColumnToggle(): bool
    {
        return $this->columnToggle && $this->hasToggleableColumns();
    }
}
