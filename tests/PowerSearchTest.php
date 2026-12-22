<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use TranquilTools\TableBuilder\QueryBuilder;
use TranquilTools\TableBuilder\TableBuilder;
use TranquilTools\TableBuilder\Tests\Fixtures\Category;
use TranquilTools\TableBuilder\Tests\Fixtures\Product;

function powerSearchRequest(string $search): Request
{
    $request = Request::create('/', 'GET', [
        'filter' => [
            'global' => $search,
        ],
    ]);

    app()->instance('request', $request);

    return $request;
}

function powerSearchTable(string $search, bool $syntax = true): QueryBuilder
{
    $table = new QueryBuilder(Product::query(), powerSearchRequest($search));

    return powerSearchFilters($table, $syntax);
}

function powerSearchFilters(QueryBuilder $table, bool $syntax = true): QueryBuilder
{
    $table
        ->column('name')
        ->defaultSort('name')
        ->withGlobalSearch(columns: ['name'], syntax: $syntax)
        ->selectFilter('category_id', [1 => 'Garden', 2 => 'Indoor'], 'Category', multiple: true, searchKey: 'category')
        ->selectFilter('category.name', ['Garden' => 'Garden', 'Indoor' => 'Indoor'], 'Group', searchKey: 'group')
        ->textFilter('sku', 'SKU')
        ->numberFilter('price', 'Price')
        ->dateFilter('released_on', 'Released', searchKey: 'released')
        ->toggleFilter('active', [
            'all' => 'All',
            'yes' => 'Yes',
            'no' => 'No',
        ], fn (Builder $query, string $value): Builder => match ($value) {
            'yes' => $query->where('is_active', true),
            'no' => $query->where('is_active', false),
            default => $query,
        });

    return $table;
}

/**
 * @return list<string>
 */
function powerSearchNames(QueryBuilder $table): array
{
    return array_column($table->toArray()['data'], 'name');
}

beforeEach(function () {
    $garden = Category::query()
        ->create([
            'name' => 'Garden',
        ]);

    $indoor = Category::query()
        ->create([
            'name' => 'Indoor',
        ]);

    Product::query()
        ->insert([
            [
                'name' => 'Chair',
                'sku' => 'AAA-1',
                'price' => 30,
                'is_active' => true,
                'category_id' => $garden->id,
                'released_on' => '2026-09-20',
            ],
            [
                'name' => 'Table',
                'sku' => 'BBB-2',
                'price' => 20,
                'is_active' => false,
                'category_id' => $indoor->id,
                'released_on' => '2026-10-05',
            ],
            [
                'name' => 'Bench',
                'sku' => 'CCC-3',
                'price' => 10,
                'is_active' => true,
                'category_id' => $garden->id,
                'released_on' => null,
            ],
            [
                'name' => 'Lamp',
                'sku' => 'DDD-4',
                'price' => 15,
                'is_active' => true,
                'category_id' => null,
                'released_on' => '2026-11-12',
            ],
        ]);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('searches the whole term as text without the syntax opt in', function () {
    expect(powerSearchNames(powerSearchTable('category:garden', syntax: false)))->toBe([])
        ->and(powerSearchTable('category:garden', syntax: false)->parsedSearch())->toBeNull();
});

it('applies select tokens on an option key or label', function (string $search, array $names) {
    expect(powerSearchNames(powerSearchTable($search)))->toBe($names);
})->with([
    'label' => [
        'category:garden',
        [
            'Bench',
            'Chair',
        ],
    ],
    'key' => [
        'CATEGORY:2',
        ['Table'],
    ],
    'list' => [
        'category:indoor,garden',
        [
            'Bench',
            'Chair',
            'Table',
        ],
    ],
    'same key twice' => [
        'category:garden category:indoor',
        [],
    ],
    'relation' => [
        'group:indoor',
        ['Table'],
    ],
]);

it('keeps rows without a value when a token is negated', function (string $search, array $names) {
    expect(powerSearchNames(powerSearchTable($search)))->toBe($names);
})->with([
    'select' => [
        '-category:garden',
        [
            'Lamp',
            'Table',
        ],
    ],
    'select list' => [
        '-category:garden,indoor',
        ['Lamp'],
    ],
    'relation' => [
        '-group:garden',
        [
            'Lamp',
            'Table',
        ],
    ],
    'date' => [
        '-released:2026-10-05',
        [
            'Bench',
            'Chair',
            'Lamp',
        ],
    ],
]);

it('applies text tokens like the text filter', function () {
    expect(powerSearchNames(powerSearchTable('sku:aa')))->toBe(['Chair'])
        ->and(powerSearchNames(powerSearchTable('sku:aa,bb')))->toBe(['Chair', 'Table'])
        ->and(powerSearchNames(powerSearchTable('-sku:aa')))->toBe(['Bench', 'Lamp', 'Table']);
});

it('applies number tokens', function (string $search, array $names) {
    expect(powerSearchNames(powerSearchTable($search)))->toBe($names);
})->with([
    'greater' => [
        'price:>15',
        [
            'Chair',
            'Table',
        ],
    ],
    'at least' => [
        'price:>=15',
        [
            'Chair',
            'Lamp',
            'Table',
        ],
    ],
    'range' => [
        'price:10..15',
        [
            'Bench',
            'Lamp',
        ],
    ],
    'exact list' => [
        'price:10,30',
        [
            'Bench',
            'Chair',
        ],
    ],
    'negated' => [
        '-price:<=15',
        [
            'Chair',
            'Table',
        ],
    ],
]);

it('applies date tokens', function (string $search, array $names) {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-06 12:00'));

    expect(powerSearchNames(powerSearchTable($search)))->toBe($names);
})->with([
    'from' => [
        'released:>=2026-10-01',
        [
            'Lamp',
            'Table',
        ],
    ],
    'before' => [
        'released:<2026-10-05',
        ['Chair'],
    ],
    'yesterday' => [
        'released:yesterday',
        ['Table'],
    ],
    'range' => [
        'released:2026-09-01..yesterday',
        [
            'Chair',
            'Table',
        ],
    ],
]);

it('applies toggle tokens through the callback of the filter', function () {
    expect(powerSearchNames(powerSearchTable('active:no')))->toBe(['Table'])
        ->and(powerSearchNames(powerSearchTable('-active:no')))->toBe(['Bench', 'Chair', 'Lamp'])
        ->and(powerSearchNames(powerSearchTable('-active:all')))->toBe(['Bench', 'Chair', 'Lamp', 'Table']);
});

it('applies tokens and the free text together with the filters of the dropdown', function () {
    $table = new QueryBuilder(Product::query(), Request::create('/', 'GET', [
        'filter' => [
            'global' => 'category:garden ch',
            'price' => '20..',
        ],
    ]));

    expect(powerSearchNames(powerSearchFilters($table)))->toBe(['Chair']);
});

it('normalizes only the free text', function () {
    $table = new QueryBuilder(Product::query(), powerSearchRequest('category:garden BEN'));
    $table->column('name')->selectFilter('category_id', [1 => 'Garden'], searchKey: 'category')
        ->withGlobalSearch(columns: ['name'], normalize: fn (string $term): string => strtolower($term), syntax: true);

    expect(powerSearchNames($table))->toBe(['Bench']);
});

it('ignores an invalid token with a notice and applies the rest', function (string $search, array $names, string $message) {
    $table = powerSearchTable($search);

    expect(powerSearchNames($table))->toBe($names)
        ->and($table->parsedSearch()->notices)->toBe([
            [
                'token' => explode(' ', $search)[0],
                'message' => $message,
            ],
        ]);
})->with([
    'unknown key' => [
        'catgory:garden price:30',
        ['Chair'],
        'Unknown filter "catgory". Did you mean "category"?',
    ],
    'unknown value' => [
        'category:gardne price:30',
        ['Chair'],
        'Unknown value "gardne" for Category. Did you mean "Garden"?',
    ],
    'unknown value without a suggestion' => [
        'category:kitchen,garden price:30',
        ['Chair'],
        'Unknown value "kitchen" for Category.',
    ],
    'number' => [
        'price:lots category:indoor',
        ['Table'],
        '"lots" is not a number for Price.',
    ],
    'date' => [
        'released:soon category:indoor',
        ['Table'],
        '"soon" is not a date for Released.',
    ],
]);

it('ignores a token without a value without a notice', function () {
    $table = powerSearchTable('category:');

    expect(powerSearchNames($table))->toHaveCount(4)
        ->and($table->parsedSearch()->notices)->toBe([]);
});

it('only knows filters under their search key', function () {
    $table = powerSearchTable('category_id:1');

    expect(powerSearchNames($table))->toHaveCount(4)
        ->and($table->parsedSearch()->notices[0]['message'])->toBe('Unknown filter "category_id". Did you mean "category"?');
});

it('leaves a filter out of the syntax with a search key of false', function () {
    $table = new QueryBuilder(Product::query(), powerSearchRequest('price:10'));
    $table->column('name')->numberFilter('price', searchKey: false)->withGlobalSearch(columns: ['name'], syntax: true);

    expect(powerSearchNames($table))->toHaveCount(4)
        ->and($table->parsedSearch()->notices)->toHaveCount(1);
});

it('refuses a search key the syntax cannot read', function () {
    TableBuilder::for([])->textFilter('sku', searchKey: 'stock keeping');
})->throws(InvalidArgumentException::class);

it('applies tokens on a plain database query', function () {
    $table = new QueryBuilder(DB::table('products'), powerSearchRequest('-category:garden price:>15'));
    $table
        ->column('name')
        ->withGlobalSearch(columns: ['name'], syntax: true)
        ->selectFilter('category_id', [1 => 'Garden', 2 => 'Indoor'], searchKey: 'category')
        ->numberFilter('price');

    expect(powerSearchNames($table))->toBe(['Table']);
});

it('applies only the free text on a collection resource', function () {
    $table = new TableBuilder(collect([
        [
            'name' => 'Chair',
            'status' => 'open',
        ],
        [
            'name' => 'Table',
            'status' => 'closed',
        ],
    ]), powerSearchRequest('status:closed chair'));

    $table->column('name')->selectFilter('status', ['open' => 'Open', 'closed' => 'Closed'])->withGlobalSearch(columns: ['name'], syntax: true);

    expect(array_column($table->toArray()['data'], 'name'))->toBe(['Chair']);
});

function callbackSearchTable(string $search): QueryBuilder
{
    $table = new QueryBuilder(Product::query(), powerSearchRequest($search));

    return $table
        ->column('name')
        ->defaultSort('name')
        ->withGlobalSearch(columns: ['name'], syntax: true)
        ->callbackFilter('cheap', ['yes' => 'Yes'], fn (Builder $query): Builder => $query->where('price', '<', 20))
        ->callbackFilter(
            'product',
            [],
            fn (Builder $query, string $value): Builder => $query->where('name', $value),
            validateUsing: fn (string $value): bool|string => preg_match('/^#\d+$/', $value) === 1 ? true : 'Use a # and a number.',
            applyUsing: fn (Builder $query, string $value, bool $negated): Builder => $query->where('id', $negated ? '!=' : '=', (int) ltrim($value, '#')),
        )
        ->callbackFilter('code', [], fn (Builder $query, string $value): Builder => $query->where('sku', $value), validateUsing: fn (string $value): bool => str_contains($value, '-'));
}

it('applies callback tokens through the callback, negated with whereNot', function () {
    expect(powerSearchNames(callbackSearchTable('cheap:yes')))->toBe(['Bench', 'Lamp'])
        ->and(powerSearchNames(callbackSearchTable('-cheap:yes')))->toBe(['Chair', 'Table']);
});

it('validates and applies callback tokens with the hooks of the filter', function (string $search, array $names) {
    expect(powerSearchNames(callbackSearchTable($search)))->toBe($names);
})->with([
    'single' => [
        'product:#1',
        ['Chair'],
    ],
    'list' => [
        'product:#1,#2',
        [
            'Chair',
            'Table',
        ],
    ],
    'negated list' => [
        '-product:#1,#2',
        [
            'Bench',
            'Lamp',
        ],
    ],
    'validated without apply' => [
        'code:CCC-3',
        ['Bench'],
    ],
]);

it('ignores a callback token its validator refuses', function (string $search, string $message) {
    $table = callbackSearchTable($search);

    expect(powerSearchNames($table))->toHaveCount(4)
        ->and($table->parsedSearch()->notices[0]['message'])->toBe($message);
})->with([
    'own message' => [
        'product:chair',
        'Use a # and a number.',
    ],
    'refused' => [
        'code:CCC3',
        '"CCC3" is not a valid value for Code.',
    ],
]);

it('sends the searchable keys and the notices in the payload', function () {
    $payload = callbackSearchTable('cheap:no')->toArray();

    expect($payload['schemaVersion'])->toBe('1.21')
        ->and($payload['searchSyntax'])->toBe([
            'keys' => [
                [
                    'key' => 'cheap',
                    'label' => 'Cheap',
                    'type' => 'select',
                    'options' => [
                        [
                            'value' => 'yes',
                            'label' => 'Yes',
                        ],
                    ],
                ],
                [
                    'key' => 'product',
                    'label' => 'Product',
                    'type' => 'text',
                    'options' => [],
                ],
                [
                    'key' => 'code',
                    'label' => 'Code',
                    'type' => 'text',
                    'options' => [],
                ],
            ],
            'notices' => [
                [
                    'token' => 'cheap:no',
                    'message' => 'Unknown value "no" for Cheap.',
                ],
            ],
        ]);
});

it('sends the type of every searchable filter and no syntax without the opt in', function () {
    $payload = powerSearchTable('')->toArray();

    expect(array_column($payload['searchSyntax']['keys'], 'type', 'key'))->toBe([
        'category' => 'select',
        'group' => 'select',
        'sku' => 'text',
        'price' => 'number',
        'released' => 'date',
        'active' => 'toggle',
    ])->and($payload['searchSyntax']['notices'])->toBe([])
        ->and(powerSearchTable('', syntax: false)->toArray()['searchSyntax'])->toBeNull();
});
