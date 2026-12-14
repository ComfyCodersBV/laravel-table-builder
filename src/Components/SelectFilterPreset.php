<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Components;

use InvalidArgumentException;

final class SelectFilterPreset
{
    /**
     * @param  list<string>  $values
     */
    public function __construct(
        public readonly string $label,
        public readonly array $values,
    ) {}

    /**
     * @return array{label: string, values: list<string>}
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'values' => $this->values,
        ];
    }

    /**
     * @param  array<int|string, array<int, int|string>>  $presets
     * @param  array<int|string, mixed>  $options
     * @return list<SelectFilterPreset>
     */
    public static function normalize(string $filterKey, array $presets, array $options, bool $multiple): array
    {
        if ($presets === []) {
            return [];
        }

        if (! $multiple) {
            throw new InvalidArgumentException("The [{$filterKey}] filter takes presets only with multiple: true.");
        }

        $optionValues = array_map(fn (int|string $value): string => (string) $value, array_keys($options));

        $normalized = [];

        foreach ($presets as $label => $values) {
            $normalized[] = self::fromDefinition($filterKey, (string) $label, $values, $optionValues);
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $optionValues
     */
    private static function fromDefinition(string $filterKey, string $label, mixed $values, array $optionValues): self
    {
        if ($label === '') {
            throw new InvalidArgumentException("A preset of the [{$filterKey}] filter needs a label.");
        }

        if (! is_array($values) || $values === []) {
            throw new InvalidArgumentException("The preset [{$label}] of the [{$filterKey}] filter needs a list of option values.");
        }

        $values = array_values(array_unique(array_map(
            fn (mixed $value): string => is_int($value) || is_string($value) ? (string) $value : '',
            $values,
        )));

        foreach ($values as $value) {
            if (! in_array($value, $optionValues, true) || $value === '') {
                throw new InvalidArgumentException("The value [{$value}] of the preset [{$label}] is not an option of the [{$filterKey}] filter.");
            }
        }

        return new self($label, $values);
    }
}
