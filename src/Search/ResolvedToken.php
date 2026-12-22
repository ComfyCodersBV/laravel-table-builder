<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Search;

use TranquilTools\TableBuilder\Components\Filter;

final readonly class ResolvedToken
{
    /**
     * @param  list<string|NumberCondition|DateCondition>  $values
     */
    public function __construct(
        public string $raw,
        public Filter $filter,
        public array $values,
        public bool $negated,
    ) {}

    /**
     * @return list<string>
     */
    public function stringValues(): array
    {
        return array_values(array_filter($this->values, is_string(...)));
    }
}
