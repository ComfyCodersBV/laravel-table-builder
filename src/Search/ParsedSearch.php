<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Search;

final readonly class ParsedSearch
{
    /**
     * @param  list<ResolvedToken>  $tokens
     * @param  list<array{token: string, message: string}>  $notices
     */
    public function __construct(
        public array $tokens,
        public string $freeText,
        public array $notices,
    ) {}
}
