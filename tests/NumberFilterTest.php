<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use TranquilTools\TableBuilder\QueryBuilder;
use TranquilTools\TableBuilder\Tests\Fixtures\Product;

function pricedProductsTable(string $uri = '/'): QueryBuilder
{
    $request = Request::create($uri);

    app()->instance('request', $request);

    return new QueryBuilder(Product::query(), $request);
}

/**
 * @return list<string>
 */
function pricedNames(QueryBuilder $table): array
{
    return array_column($table->toArray()['data'], 'name');
}

beforeEach(function () {
    Product::query()
        ->insert([
            [
                'name' => 'Cheap',
                'sku' => 'C',
                'price' => 5,
            ],
            [
                'name' => 'Middle',
                'sku' => 'M',
                'price' => 50,
            ],
            [
                'name' => 'Expensive',
                'sku' => 'E',
                'price' => 500,
            ],
        ]);
});

it('filters on a number range with both ends', function () {
    $table = pricedProductsTable('/?filter[price]=10..500');
    $table->column('name')->numberFilter('price');

    expect(pricedNames($table))->toBe(['Middle', 'Expensive']);
});

it('filters on a number range with one end', function (string $value, array $names) {
    $table = pricedProductsTable("/?filter[price]={$value}");
    $table->column('name')->numberFilter('price');

    expect(pricedNames($table))->toBe($names);
})->with([
    'minimum' => [
        '50..',
        [
            'Middle',
            'Expensive',
        ],
    ],
    'maximum' => [
        '..50',
        [
            'Cheap',
            'Middle',
        ],
    ],
]);

it('filters on an exact number and a decimal bound', function () {
    $exact = pricedProductsTable('/?filter[amount]=50');
    $exact->column('name')->numberFilter('amount', column: 'price');

    $decimal = pricedProductsTable('/?filter[amount]=4.5..5.5');
    $decimal->column('name')->numberFilter('amount', column: 'price');

    expect(pricedNames($exact))->toBe(['Middle'])
        ->and(pricedNames($decimal))->toBe(['Cheap']);
});

it('ignores a bound that is not a number', function () {
    $table = pricedProductsTable('/?filter[price]=abc..50');
    $table->column('name')->numberFilter('price');

    expect(pricedNames($table))->toBe(['Cheap', 'Middle']);
});

it('filters a plain database query on a number range', function () {
    $request = Request::create('/?filter[price]=40..60');

    app()->instance('request', $request);

    $table = new QueryBuilder(DB::table('products'), $request);
    $table->column('name')->numberFilter('price');

    expect(pricedNames($table))->toBe(['Middle']);
});

it('sends the number filter with its type and value', function () {
    $table = pricedProductsTable('/?filter[price]=10..');
    $table->column('name')->numberFilter('price', 'Price', pinned: true);

    expect($table->toArray()['filters']->first()->toArray())->toMatchArray([
        'key' => 'price',
        'label' => 'Price',
        'type' => 'number',
        'value' => '10..',
        'pinned' => true,
    ]);
});
