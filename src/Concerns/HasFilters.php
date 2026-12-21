<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use TranquilTools\TableBuilder\Components\DateRangePreset;
use TranquilTools\TableBuilder\Components\Filter;
use TranquilTools\TableBuilder\Components\SelectFilterPreset;

trait HasFilters
{
    /**
     * @param  array<string, list<int|string>>  $presets
     */
    public function selectFilter(
        string $key,
        array $options,
        ?string $label = null,
        ?string $defaultValue = null,
        bool $noFilterOption = true,
        ?string $noFilterOptionLabel = null,
        bool $multiple = false,
        array $presets = [],
        bool $pinned = false,
    ): self {
        $this->guardMultipleOptions($key, $options, $multiple);

        $selectPresets = SelectFilterPreset::normalize($key, $presets, $options, $multiple);

        $this->filters = $this->filters->reject(function (Filter $filter) use ($key) {
            return $filter->key === $key;
        })->push(new Filter(
            key: $key,
            label: $label ?: Str::headline($key),
            options: $options,
            value: $defaultValue,
            noFilterOption: $noFilterOption,
            noFilterOptionLabel: $noFilterOptionLabel ?: '-',
            type: 'select',
            multiple: $multiple,
            selectPresets: $selectPresets,
            pinned: $pinned,
        ))->values();

        return $this;
    }

    public function textFilter(
        string $key,
        ?string $label = null,
        ?string $defaultValue = null,
        bool $pinned = false,
    ): self {
        $this->filters = $this->filters->reject(function (Filter $filter) use ($key) {
            return $filter->key === $key;
        })->push(new Filter(
            key: $key,
            label: $label ?: Str::headline($key),
            options: [],
            value: $defaultValue,
            noFilterOption: false,
            noFilterOptionLabel: '-',
            type: 'text',
            pinned: $pinned,
        ))->values();

        return $this;
    }

    /**
     * @param  array<string, list<int|string>>  $presets
     */
    public function callbackFilter(
        string $key,
        array $options,
        callable $callback,
        ?string $label = null,
        ?string $defaultValue = null,
        bool $noFilterOption = true,
        ?string $noFilterOptionLabel = null,
        bool $multiple = false,
        array $presets = [],
        bool $pinned = false,
    ): self {
        $this->guardMultipleOptions($key, $options, $multiple);

        $selectPresets = SelectFilterPreset::normalize($key, $presets, $options, $multiple);

        $this->filters = $this->filters->reject(function (Filter $filter) use ($key) {
            return $filter->key === $key;
        })->push(new Filter(
            key: $key,
            label: $label ?: Str::headline($key),
            options: $options,
            value: $defaultValue,
            noFilterOption: $noFilterOption,
            noFilterOptionLabel: $noFilterOptionLabel ?: '-',
            type: 'select',
            callback: $callback,
            multiple: $multiple,
            selectPresets: $selectPresets,
            pinned: $pinned,
        ))->values();

        return $this;
    }

    public function toggleFilter(
        string $key,
        array $options,
        callable $callback,
        ?string $label = null,
        int|string|null $defaultValue = null,
    ): self {
        if (count($options) < 2) {
            throw new InvalidArgumentException("The toggle filter [{$key}] needs at least two options.");
        }

        $defaultValue ??= array_key_first($options);

        if (! array_key_exists($defaultValue, $options)) {
            throw new InvalidArgumentException("The default value [{$defaultValue}] is not one of the options of the [{$key}] toggle filter.");
        }

        return $this->pushFilter(new Filter(
            key: $key,
            label: $label ?: Str::headline($key),
            options: $options,
            value: (string) $defaultValue,
            noFilterOption: false,
            noFilterOptionLabel: '-',
            type: 'select',
            callback: $callback,
            toggle: true,
            defaultValue: (string) $defaultValue,
        ));
    }

    public function dateFilter(
        string $key,
        ?string $label = null,
        ?string $defaultValue = null,
        ?string $column = null,
        ?string $timezone = null,
        ?bool $dateOnly = null,
        bool $pinned = false,
    ): self {
        return $this->pushFilter(new Filter(
            key: $key,
            label: $label ?: Str::headline($key),
            options: [],
            value: $defaultValue,
            noFilterOption: false,
            noFilterOptionLabel: '-',
            type: 'date',
            column: $column,
            timezone: $timezone ?? $this->defaultDisplayTimezone(),
            dateOnly: $dateOnly,
            pinned: $pinned,
        ));
    }

    public function numberFilter(
        string $key,
        ?string $label = null,
        ?string $column = null,
        ?string $defaultValue = null,
        bool $pinned = false,
    ): self {
        return $this->pushFilter(new Filter(
            key: $key,
            label: $label ?: Str::headline($key),
            options: [],
            value: $defaultValue,
            noFilterOption: false,
            noFilterOptionLabel: '-',
            type: 'number',
            column: $column,
            pinned: $pinned,
        ));
    }

    /**
     * @param  array<int|string, string|Closure|DateRangePreset>  $presets
     */
    public function dateRangeFilter(
        string $key,
        ?string $label = null,
        ?string $defaultFrom = null,
        ?string $defaultTo = null,
        ?string $column = null,
        ?string $endColumn = null,
        ?string $timezone = null,
        array $presets = [],
        ?string $defaultPreset = null,
        ?bool $dateOnly = null,
        bool $pinned = false,
    ): self {
        $presets = DateRangePreset::normalize($presets);

        if (! is_null($defaultPreset) && ! array_key_exists($defaultPreset, $presets)) {
            throw new InvalidArgumentException("The default preset [{$defaultPreset}] is not one of the presets of the [{$key}] filter.");
        }

        return $this->pushFilter(new Filter(
            key: $key,
            label: $label ?: Str::headline($key),
            options: [],
            value: $defaultPreset ?? $this->defaultDateRange($defaultFrom, $defaultTo),
            noFilterOption: false,
            noFilterOptionLabel: '-',
            type: 'date_range',
            column: $column,
            endColumn: $endColumn,
            timezone: $timezone ?? $this->defaultDisplayTimezone(),
            presets: $presets,
            dateOnly: $dateOnly,
            pinned: $pinned,
        ));
    }

    private function guardMultipleOptions(string $key, array $options, bool $multiple): void
    {
        if (! $multiple) {
            return;
        }

        foreach (array_keys($options) as $value) {
            if (str_contains((string) $value, ',')) {
                throw new InvalidArgumentException("The option [{$value}] of the multiple [{$key}] filter contains a comma, which separates its values.");
            }
        }
    }

    private function defaultDateRange(?string $from, ?string $to): ?string
    {
        if (is_null($from) && is_null($to)) {
            return null;
        }

        return "{$from}..{$to}";
    }

    private function defaultDisplayTimezone(): ?string
    {
        $timezone = config('table-builder.display_timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : null;
    }

    private function pushFilter(Filter $filter): self
    {
        $this->filters = $this->filters
            ->reject(fn (Filter $existing) => $existing->key === $filter->key)
            ->push($filter)
            ->values();

        return $this;
    }

    public function filters(): Collection
    {
        $queryFilters = $this->query('filter', []);

        $queryFilters = is_array($queryFilters) ? $queryFilters : [];

        return $this->filters->map->clone()->keyBy->key->each(function (Filter $filter) use ($queryFilters) {
            if (! array_key_exists($filter->key, $queryFilters) || is_array($queryFilters[$filter->key])) {
                return;
            }

            if (! $filter->acceptsValue((string) $queryFilters[$filter->key])) {
                return;
            }

            $filter->value = $filter->toggle ? (string) $queryFilters[$filter->key] : $queryFilters[$filter->key];
        });
    }

    public function hasFilters(): bool
    {
        return $this->filters->isNotEmpty();
    }

    public function hasFiltersEnabled(): bool
    {
        return $this->filters()->filter->hasValue()->isNotEmpty();
    }
}
