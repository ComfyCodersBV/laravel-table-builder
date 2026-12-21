<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use TranquilTools\TableBuilder\Search\DateCondition;
use TranquilTools\TableBuilder\Search\NumberCondition;
use TranquilTools\TableBuilder\Search\SearchSyntax;
use TranquilTools\TableBuilder\Search\SearchToken;

/**
 * @return list<array{key: string, values: list<string>, negated: bool}>
 */
function syntaxTokens(string $input): array
{
    return array_map(fn (SearchToken $token): array => [
        'key' => $token->key,
        'values' => $token->values,
        'negated' => $token->negated,
    ], SearchSyntax::tokenize($input)['tokens']);
}

it('splits key value tokens from the free text', function () {
    $parsed = SearchSyntax::tokenize('john status:open "big deal" doe');

    expect(syntaxTokens('john status:open "big deal" doe'))->toBe([
        [
            'key' => 'status',
            'values' => ['open'],
            'negated' => false,
        ],
    ])->and($parsed['freeText'])->toBe('john "big deal" doe');
});

it('reads a list, a negation and quoted values', function () {
    expect(syntaxTokens('-status:open,"in progress" company:"Acme, Inc"'))->toBe([
        [
            'key' => 'status',
            'values' => [
                'open',
                'in progress',
            ],
            'negated' => true,
        ],
        [
            'key' => 'company',
            'values' => ['Acme, Inc'],
            'negated' => false,
        ],
    ]);
});

it('keeps a token without a value and drops empty list entries', function () {
    expect(syntaxTokens('status: country:nl,,be'))->toBe([
        [
            'key' => 'status',
            'values' => [],
            'negated' => false,
        ],
        [
            'key' => 'country',
            'values' => [
                'nl',
                'be',
            ],
            'negated' => false,
        ],
    ]);
});

it('treats a quoted term, a time and a lone minus as free text', function () {
    $parsed = SearchSyntax::tokenize('"status:open" 10:30 -foo');

    expect($parsed['tokens'])->toBe([])
        ->and($parsed['freeText'])->toBe('"status:open" 10:30 -foo');
});

it('parses number conditions', function (string $value, ?array $expected) {
    $condition = NumberCondition::parse($value);

    expect(is_null($condition) ? null : [
        $condition->from,
        $condition->to,
        $condition->fromInclusive,
        $condition->toInclusive,
    ])->toBe($expected);
})->with([
    'exact' => ['42', [42, 42, true, true]],
    'equals' => ['=1.5', [1.5, 1.5, true, true]],
    'greater' => ['>2000', [2000, null, false, true]],
    'at least' => ['>=10', [10, null, true, true]],
    'less' => ['<5', [null, 5, true, false]],
    'at most' => ['<=5', [null, 5, true, true]],
    'range' => ['10..50', [10, 50, true, true]],
    'open range' => ['10..', [10, null, true, true]],
    'text' => ['many', null],
    'bad bound' => ['10..x', null],
    'empty range' => ['..', null],
    'operator only' => ['>', null],
]);

it('parses date conditions in the timezone of the filter', function (string $value, ?array $expected) {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-03-10 23:30', 'UTC'));

    $condition = DateCondition::parse($value, 'Europe/Amsterdam');

    expect(is_null($condition) ? null : [
        $condition->from,
        $condition->to,
    ])->toBe($expected);

    CarbonImmutable::setTestNow();
})->with([
    'today' => ['today', ['2026-03-11', '2026-03-11']],
    'yesterday' => ['Yesterday', ['2026-03-10', '2026-03-10']],
    'iso date' => ['2026-01-01', ['2026-01-01', '2026-01-01']],
    'after' => ['>2026-01-01', ['2026-01-02', null]],
    'from' => ['>=2026-01-01', ['2026-01-01', null]],
    'before' => ['<2026-01-01', [null, '2025-12-31']],
    'until' => ['<=today', [null, '2026-03-11']],
    'range' => ['2026-01-01..2026-01-31', ['2026-01-01', '2026-01-31']],
    'open range' => ['..yesterday', [null, '2026-03-10']],
    'invalid date' => ['2026-02-30', null],
    'text' => ['soon', null],
]);
