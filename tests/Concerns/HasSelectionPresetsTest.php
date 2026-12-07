<?php

declare(strict_types=1);

use TranquilTools\TableBuilder\TableBuilder;
use TranquilTools\TableBuilder\Tests\Fixtures\Product;

it('sends the selection presets without their callbacks', function () {
    $payload = TableBuilder::for([])
        ->selectionPreset('Select inactive', fn (array $row): bool => true)
        ->selectionPreset('Select expensive', fn (array $row): bool => true, icon: 'list-checks')
        ->toArray();

    expect($payload['selectionPresets'])->toBe([
        [
            'key' => '0',
            'label' => 'Select inactive',
            'icon' => null,
        ],
        [
            'key' => '1',
            'label' => 'Select expensive',
            'icon' => 'list-checks',
        ],
    ]);
});

it('sends no selection presets by default', function () {
    expect(TableBuilder::for([])->toArray()['selectionPresets'])->toBe([]);
});

it('marks each row with the keys of the presets it matches', function () {
    Product::create(['name' => 'Chair', 'sku' => 'A', 'is_active' => false]);
    Product::create(['name' => 'Table', 'sku' => 'B']);
    Product::create(['name' => 'Lamp', 'sku' => 'C', 'is_active' => false]);

    $rows = TableBuilder::for(Product::query())
        ->column('name')
        ->selectionPreset('Select inactive', fn (Product $product): bool => ! $product->is_active)
        ->selectionPreset('Select lamps', fn (Product $product): bool => $product->name === 'Lamp')
        ->toArray()['data'];

    expect($rows[0]['__selectionPresets'])->toBe(['0'])
        ->and($rows[1])->not->toHaveKey('__selectionPresets')
        ->and($rows[2]['__selectionPresets'])->toBe(['0', '1']);
});

it('adds no preset keys to the rows of a table without selection presets', function () {
    $rows = TableBuilder::for(collect([
        ['id' => 1, 'name' => 'Chair'],
    ]))
        ->column('name')
        ->toArray()['data'];

    expect($rows[0])->not->toHaveKey('__selectionPresets');
});

it('refuses a row that already has a __selectionPresets value', function () {
    TableBuilder::for(collect([
        ['id' => 1, '__selectionPresets' => ['from-the-data']],
    ]))
        ->selectionPreset('Select all', fn (array $row): bool => true)
        ->toArray();
})->throws(LogicException::class);
