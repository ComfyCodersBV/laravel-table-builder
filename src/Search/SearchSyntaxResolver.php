<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Search;

use TranquilTools\TableBuilder\Components\Filter;
use TranquilTools\TableBuilder\Support\TableTranslations;

final class SearchSyntaxResolver
{
    /**
     * @var array<string, Filter>
     */
    private array $filters = [];

    /**
     * @param  iterable<Filter>  $filters
     */
    public function __construct(iterable $filters)
    {
        foreach ($filters as $filter) {
            $key = $filter->syntaxKey();

            if (is_null($key) || preg_match(SearchSyntax::KEY_PATTERN, $key) !== 1) {
                continue;
            }

            $this->filters[mb_strtolower($key)] = $filter;
        }
    }

    /**
     * @return array<string, Filter>
     */
    public function filters(): array
    {
        return $this->filters;
    }

    public function resolve(string $input): ParsedSearch
    {
        ['tokens' => $tokens, 'freeText' => $freeText] = SearchSyntax::tokenize($input);

        $resolved = [];
        $notices = [];

        foreach ($tokens as $token) {
            if ($token->values === []) {
                continue;
            }

            $filter = $this->filters[mb_strtolower($token->key)] ?? null;

            if (is_null($filter)) {
                $notices[] = $this->notice($token, $this->message(
                    'unknown_key',
                    [
                        'key' => $token->key,
                    ],
                    self::closest($token->key, $this->searchKeys()),
                ));

                continue;
            }

            $values = [];

            foreach ($token->values as $value) {
                $result = $this->resolveValue($filter, $value);

                if (is_array($result)) {
                    $notices[] = $this->notice($token, $result['message']);

                    continue 2;
                }

                $values[] = $result;
            }

            $resolved[] = new ResolvedToken($token->raw, $filter, $values, $token->negated);
        }

        return new ParsedSearch($resolved, $freeText, $notices);
    }

    /**
     * @return string|NumberCondition|DateCondition|array{message: string}
     */
    private function resolveValue(Filter $filter, string $value): string|NumberCondition|DateCondition|array
    {
        if ($filter->type === 'number') {
            return NumberCondition::parse($value) ?? $this->invalid('invalid_number', $filter, $value);
        }

        if ($filter->isDateFilter()) {
            return DateCondition::parse($value, $filter->displayTimezone()) ?? $this->invalid('invalid_date', $filter, $value);
        }

        if ($filter->type === 'text') {
            return $value;
        }

        $option = self::matchingOption($filter, $value);

        if (! is_null($option)) {
            return $option;
        }

        if (is_callable($filter->validateUsing)) {
            return $this->validated($filter, $value);
        }

        if ($filter->options === [] && is_callable($filter->callback)) {
            return $value;
        }

        return [
            'message' => $this->message(
                'unknown_value',
                [
                    'value' => $value,
                    'label' => $filter->label,
                ],
                self::closest($value, self::optionCandidates($filter)),
            ),
        ];
    }

    /**
     * @return string|array{message: string}
     */
    private function validated(Filter $filter, string $value): string|array
    {
        $validate = $filter->validateUsing;
        $result = $validate($value);

        if ($result === true) {
            return $value;
        }

        if (is_string($result) && $result !== '') {
            return [
                'message' => $result,
            ];
        }

        return $this->invalid('invalid_value', $filter, $value);
    }

    private static function matchingOption(Filter $filter, string $value): ?string
    {
        $needle = mb_strtolower($value);

        foreach ($filter->options as $key => $label) {
            if (mb_strtolower((string) $key) === $needle || mb_strtolower((string) $label) === $needle) {
                return (string) $key;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function optionCandidates(Filter $filter): array
    {
        $candidates = [];

        foreach ($filter->options as $key => $label) {
            $candidates[] = (string) $key;
            $candidates[] = (string) $label;
        }

        return $candidates;
    }

    /**
     * @return list<string>
     */
    private function searchKeys(): array
    {
        return array_values(array_map(fn (Filter $filter): string => (string) $filter->syntaxKey(), $this->filters));
    }

    /**
     * @return array{message: string}
     */
    private function invalid(string $type, Filter $filter, string $value): array
    {
        return [
            'message' => $this->message($type, [
                'value' => $value,
                'label' => $filter->label,
            ]),
        ];
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function message(string $type, array $replace, ?string $suggestion = null): string
    {
        $message = (string) TableTranslations::get("search_syntax.{$type}", $replace);

        if (is_null($suggestion)) {
            return $message;
        }

        return sprintf('%s %s', $message, TableTranslations::get('search_syntax.did_you_mean', [
            'suggestion' => $suggestion,
        ]));
    }

    /**
     * @return array{token: string, message: string}
     */
    private function notice(SearchToken $token, string $message): array
    {
        return [
            'token' => $token->raw,
            'message' => $message,
        ];
    }

    /**
     * @param  list<string>  $candidates
     */
    private static function closest(string $needle, array $candidates): ?string
    {
        $needle = mb_strtolower($needle);
        $threshold = max(1, intdiv(mb_strlen($needle), 3));
        $best = null;
        $bestDistance = PHP_INT_MAX;

        foreach ($candidates as $candidate) {
            $distance = levenshtein($needle, mb_strtolower($candidate));

            if ($distance <= $threshold && $distance < $bestDistance) {
                $best = $candidate;
                $bestDistance = $distance;
            }
        }

        return $best;
    }
}
