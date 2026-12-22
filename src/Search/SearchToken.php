<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Search;

final readonly class SearchToken
{
    /**
     * @param  list<string>  $values
     */
    public function __construct(
        public string $raw,
        public string $key,
        public array $values,
        public bool $negated,
    ) {}
}
