<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Components;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

class Filter implements Arrayable
{
    public function __construct(
        public string $key,
        public string $label,
        public array $options,
        public ?string $value,
        public bool $noFilterOption,
        public string $noFilterOptionLabel,
        public string $type,
        public mixed $callback = null,
        public ?string $column = null,
        public ?string $endColumn = null,
        public ?string $timezone = null,
        public array $presets = [],
        public ?bool $dateOnly = null,
        public bool $multiple = false,
        public array $selectPresets = [],
        public bool $pinned = false,
        public bool $toggle = false,
        public ?string $defaultValue = null,
        public string|bool $searchKey = true,
        public mixed $validateUsing = null,
        public mixed $applyUsing = null,
    ) {}

    public function clone(): static
    {
        return clone $this;
    }

    public function syntaxKey(): ?string
    {
        if ($this->searchKey === false) {
            return null;
        }

        return $this->searchKey === true ? $this->key : $this->searchKey;
    }

    public function hasValue(): bool
    {
        if (is_null($this->value)) {
            return false;
        }

        if (! $this->multiple) {
            return true;
        }

        return $this->selectedValues() !== [];
    }

    /**
     * @return list<string>
     */
    public function selectedValues(): array
    {
        if (is_null($this->value)) {
            return [];
        }

        $knownValues = array_map(fn (int|string $value): string => (string) $value, array_keys($this->options));

        $values = array_map(trim(...), explode(',', $this->value));

        return array_values(array_unique(array_filter(
            $values,
            fn (string $value): bool => $value !== '' && in_array($value, $knownValues, true),
        )));
    }

    public function acceptsValue(string $value): bool
    {
        if (! $this->toggle) {
            return true;
        }

        return array_key_exists($value, $this->options);
    }

    public function isDateFilter(): bool
    {
        return in_array($this->type, ['date', 'date_range'], true);
    }

    /**
     * @return array{from: string|null, to: string|null}
     */
    public function dateRange(): array
    {
        if ($this->type === 'date') {
            $date = self::validDate($this->value);

            return [
                'from' => $date,
                'to' => $date,
            ];
        }

        $parts = explode('..', (string) $this->value, 2);

        return [
            'from' => self::validDate($parts[0]),
            'to' => self::validDate($parts[1] ?? null),
        ];
    }

    /**
     * @return array{from: int|float|null, to: int|float|null}
     */
    public function numberRange(): array
    {
        $value = (string) $this->value;

        if (! str_contains($value, '..')) {
            $number = self::validNumber($value);

            return [
                'from' => $number,
                'to' => $number,
            ];
        }

        $parts = explode('..', $value, 2);

        return [
            'from' => self::validNumber($parts[0]),
            'to' => self::validNumber($parts[1]),
        ];
    }

    public static function validNumber(string $value): int|float|null
    {
        $value = trim($value);

        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        return $value + 0;
    }

    public function preset(): ?DateRangePreset
    {
        return $this->presets[(string) $this->value] ?? null;
    }

    public function usesDateTimeBounds(): bool
    {
        return ! is_null($this->timezone) || ! is_null($this->endColumn) || ! is_null($this->preset());
    }

    public function displayTimezone(): string
    {
        return $this->timezone ?? (string) config('app.timezone', 'UTC');
    }

    /**
     * @return array{from: CarbonImmutable|null, until: CarbonImmutable|null}
     */
    public function dateTimeBounds(): array
    {
        $preset = $this->preset();

        if (! is_null($preset)) {
            return $preset->range(CarbonImmutable::now($this->displayTimezone()));
        }

        ['from' => $from, 'to' => $to] = $this->dateRange();

        return [
            'from' => is_null($from) ? null : $this->startOfDay($from),
            'until' => is_null($to) ? null : $this->startOfDay($to)->addDay(),
        ];
    }

    private function startOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->displayTimezone());
    }

    private static function validDate(?string $value): ?string
    {
        if (is_null($value) || $value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $value;
    }

    public function options(): array
    {
        $options = $this->options;

        if ($this->noFilterOption) {
            $options = Arr::prepend($options, $this->noFilterOptionLabel, '');
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function optionList(): array
    {
        $list = [];

        foreach ($this->options() as $value => $label) {
            $list[] = [
                'value' => (string) $value,
                'label' => (string) $label,
            ];
        }

        return $list;
    }

    public function toArray(): array
    {
        $array = [
            'key' => $this->key,
            'label' => $this->label,
            'options' => $this->options(),
            'optionList' => $this->optionList(),
            'value' => $this->value,
            'type' => $this->type,
            'multiple' => $this->multiple,
        ];

        $presets = [
            ...array_values($this->presets),
            ...$this->selectPresets,
        ];

        if ($presets !== []) {
            $array['presets'] = array_map(fn (DateRangePreset|SelectFilterPreset $preset): array => $preset->toArray(), $presets);
        }

        if ($this->pinned) {
            $array['pinned'] = true;
        }

        if ($this->toggle) {
            $array['toggle'] = true;
            $array['defaultValue'] = $this->defaultValue;
        }

        return $array;
    }
}
