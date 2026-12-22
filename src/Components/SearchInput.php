<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Components;

use Closure;

class SearchInput
{
    const EXACT = 'exact';

    const WILDCARD = 'wildcard';

    const WILDCARD_LEFT = 'wildcard_left';

    const WILDCARD_RIGHT = 'wildcard_right';

    public function __construct(
        public string $key,
        public array $columns,
        public string $label,
        public ?string $value = null,
        public ?Closure $normalize = null,
        public bool $syntax = false,
    ) {}

    public function clone(): static
    {
        return clone $this;
    }

    public function normalizedValue(): ?string
    {
        if (is_null($this->value)) {
            return null;
        }

        return $this->normalizeTerm($this->value);
    }

    public function normalizeTerm(string $term): string
    {
        if (is_null($this->normalize)) {
            return $term;
        }

        return (string) ($this->normalize)($term);
    }

    public function skipsTerm(string $term): bool
    {
        return (! is_null($this->normalize) || $this->syntax) && trim($term) === '';
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'columns' => $this->columns,
            'label' => $this->label,
            'value' => $this->value,
        ];
    }
}
