<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Search;

final class SearchSyntax
{
    public const KEY_PATTERN = '/^[a-z_][\w.]*$/i';

    private const TOKEN_PATTERN = '/^(-?)([a-z_][\w.]*):(.*)$/is';

    /**
     * @return array{tokens: list<SearchToken>, freeText: string}
     */
    public static function tokenize(string $input): array
    {
        $tokens = [];
        $freeText = [];

        foreach (self::chunks($input) as $chunk) {
            if (preg_match(self::TOKEN_PATTERN, $chunk, $matches) !== 1) {
                $freeText[] = $chunk;

                continue;
            }

            $tokens[] = new SearchToken(
                raw: $chunk,
                key: $matches[2],
                values: self::values($matches[3]),
                negated: $matches[1] === '-',
            );
        }

        return [
            'tokens' => $tokens,
            'freeText' => implode(' ', $freeText),
        ];
    }

    /**
     * @return list<string>
     */
    private static function chunks(string $input): array
    {
        $chunks = [];
        $current = '';
        $quoted = false;

        foreach (mb_str_split($input) as $character) {
            if ($character === '"') {
                $quoted = ! $quoted;
            }

            if (! $quoted && preg_match('/\s/u', $character) === 1) {
                $chunks[] = $current;
                $current = '';

                continue;
            }

            $current .= $character;
        }

        $chunks[] = $current;

        return array_values(array_filter($chunks, fn (string $chunk): bool => $chunk !== ''));
    }

    /**
     * @return list<string>
     */
    private static function values(string $raw): array
    {
        $values = [];
        $current = '';
        $quoted = false;

        foreach (mb_str_split($raw) as $character) {
            if ($character === '"') {
                $quoted = ! $quoted;

                continue;
            }

            if (! $quoted && $character === ',') {
                $values[] = $current;
                $current = '';

                continue;
            }

            $current .= $character;
        }

        $values[] = $current;

        return array_values(array_filter(
            array_map(trim(...), $values),
            fn (string $value): bool => $value !== '',
        ));
    }
}
