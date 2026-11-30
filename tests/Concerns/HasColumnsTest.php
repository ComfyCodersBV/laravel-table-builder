<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use TranquilTools\TableBuilder\TableBuilder;
use TranquilTools\TableBuilder\Tests\Fixtures\Product;

afterEach(function () {
    TableBuilder::defaultHighlightFirstColumn(false);
    TableBuilder::defaultColumnCanBeHidden(true);
});

it('labels a column from its key when no label is given', function () {
    $table = TableBuilder::for([]);
    $table->column('first_name');

    expect($table->columns()->first()->label)->toBe('First Name');
});

it('keeps an explicit label', function () {
    $table = TableBuilder::for([]);
    $table->column('first_name', 'Voornaam');

    expect($table->columns()->first()->label)->toBe('Voornaam');
});

it('lists the columns that are visible by default', function () {
    $table = TableBuilder::for([]);
    $table->column('name')
        ->column('sku', hidden: true)
        ->column('price', canBeHidden: false);

    expect($table->defaultVisibleToggleableColumns())->toBe(['name', 'price']);
});

it('knows whether any column can be hidden', function () {
    $withToggleable = TableBuilder::for([]);
    $withToggleable->column('name');

    $withoutToggleable = TableBuilder::for([]);
    $withoutToggleable->column('name', canBeHidden: false);

    expect($withToggleable->hasToggleableColumns())->toBeTrue()
        ->and($withoutToggleable->hasToggleableColumns())->toBeFalse();
});

it('marks only the sorted column as sorted', function () {
    $request = Request::create('/?sort=-sku');

    $table = new TableBuilder([], $request);
    $table->column('name', sortable: true)->column('sku', sortable: true);

    $columns = $table->columns()->keyBy('key');

    expect($columns['sku']->sorted)->toBe('desc')
        ->and($columns['name']->sorted)->toBeFalse();
});

it('exposes sortable and alignment in the column payload', function () {
    $table = TableBuilder::for([]);
    $table->column('name', sortable: true, alignment: 'right', clickable: false);

    expect($table->columns()->first()->toArray())
        ->toMatchArray([
            'key' => 'name',
            'sortable' => true,
            'alignment' => 'right',
            'clickable' => false,
        ]);
});

it('replaces a column when the same key is added again', function () {
    $table = TableBuilder::for([]);
    $table->column('name')->column('name', 'Second');

    expect($table->columns())->toHaveCount(1)
        ->and($table->columns()->first()->label)->toBe('Second');
});

it('registers a search input for a searchable column', function () {
    $table = TableBuilder::for([]);
    $table->column('name', searchable: true);

    expect($table->searchInputs()->has('name'))->toBeTrue();
});

it('hides columns that are not present in the columns query parameter', function () {
    $request = Request::create('/?columns[]=name');

    $table = new TableBuilder([], $request);
    $table->column('name')->column('sku');

    expect($table->columns()->keyBy('key')['sku']->hidden)->toBeTrue()
        ->and($table->columns()->keyBy('key')['name']->hidden)->toBeFalse();
});

it('ignores the columns query parameter for a column that cannot be hidden', function () {
    $request = Request::create('/?columns[]=name');

    $table = new TableBuilder([], $request);
    $table->column('name')->column('sku', canBeHidden: false);

    expect($table->columns()->keyBy('key')['sku']->hidden)->toBeFalse();
});

it('derives a column key from its label', function () {
    $table = TableBuilder::for([]);
    $table->column(label: 'First Name');

    expect($table->columns()->first()->key)->toBe('first-name');
});

it('labels a nested column key as a readable headline', function () {
    $table = TableBuilder::for([]);
    $table->column('category.name');

    expect($table->columns()->first()->label)->toBe('Category Name');
});

it('carries column classes into the payload', function () {
    $table = TableBuilder::for([]);
    $table->column('name', classes: ['w-16', 'text-right']);

    expect($table->columns()->first()->toArray()['class'])->toBe('w-16 text-right');
});

it('sends no header classes and no breakpoint by default', function () {
    $table = TableBuilder::for([]);
    $table->column('name', classes: 'text-right');

    expect($table->columns()->first()->toArray())
        ->toMatchArray([
            'class' => 'text-right',
            'head_class' => '',
            'hide_below' => null,
        ]);
});

it('carries header classes into the payload separately from the cell classes', function () {
    $table = TableBuilder::for([]);
    $table->column('amount', classes: 'font-mono', headerClasses: ['text-right', 'w-24' => true, 'hidden' => false]);

    expect($table->columns()->first()->toArray())
        ->toMatchArray([
            'class' => 'font-mono',
            'head_class' => 'text-right w-24',
        ]);
});

it('carries the breakpoint below which a column hides', function (string $breakpoint) {
    $table = TableBuilder::for([]);
    $table->column('email', hideBelow: $breakpoint);

    expect($table->toArray()['columns'][0]['hide_below'])->toBe($breakpoint);
})->with(['sm', 'md', 'lg', 'xl']);

it('rejects an unknown breakpoint for a column', function () {
    TableBuilder::for([])->column('email', hideBelow: 'tablet');
})->throws(InvalidArgumentException::class);

it('highlights the first column when that default is enabled', function () {
    TableBuilder::defaultHighlightFirstColumn(true);

    $table = TableBuilder::for([]);
    $table->column('name')->column('sku');

    $columns = $table->columns()->keyBy('key');

    expect($columns['name']->highlight)->toBeTrue()
        ->and($columns['sku']->highlight)->toBeFalse();
});

it('applies the default for hideable columns', function () {
    TableBuilder::defaultColumnCanBeHidden(false);

    $table = TableBuilder::for([]);
    $table->column('name');

    expect($table->hasToggleableColumns())->toBeFalse();
});

it('lets an explicit highlight win over the default', function () {
    TableBuilder::defaultHighlightFirstColumn(true);

    $table = TableBuilder::for([]);
    $table->column('name', highlight: false);

    expect($table->columns()->first()->highlight)->toBeFalse();
});

it('marks the default sorted column as sorted in the payload', function () {
    $table = TableBuilder::for([]);
    $table->column('price', sortable: true)->defaultSortDesc('price');

    expect($table->columns()->first()->sorted)->toBe('desc');
});

it('offers the column toggle while a column can be hidden', function () {
    $table = TableBuilder::for([]);
    $table->column('name')->column('sku', canBeHidden: false);

    expect($table->toArray()['columnToggle'])->toBeTrue();
});

it('hides the column toggle when no column can be hidden', function () {
    $table = TableBuilder::for([]);
    $table->column('name', canBeHidden: false)->column('sku', canBeHidden: false);

    expect($table->toArray()['columnToggle'])->toBeFalse();
});

it('hides the column toggle when the table turns it off', function () {
    $withoutToggle = TableBuilder::for([]);
    $withoutToggle->column('name')->withoutColumnToggle();

    $toggleOff = TableBuilder::for([]);
    $toggleOff->column('name')->columnToggle(false);

    expect($withoutToggle->toArray()['columnToggle'])->toBeFalse()
        ->and($toggleOff->toArray()['columnToggle'])->toBeFalse();
});

it('resolves a column url per row', function () {
    $table = TableBuilder::for([
        ['id' => 1, 'count' => 3],
        ['id' => 2, 'count' => 5],
    ]);
    $table->column('count', url: fn (array $row): string => "/subscribers?list={$row['id']}");

    expect($table->toArray()['columnLinks'])->toBe([
        ['count' => '/subscribers?list=1'],
        ['count' => '/subscribers?list=2'],
    ]);
});

it('leaves a column without a link on rows where the url callable returns null', function () {
    $table = TableBuilder::for([
        ['id' => 1, 'count' => 0],
        ['id' => 2, 'count' => 5],
    ]);
    $table->column('name')
        ->column('count', url: fn (array $row): ?string => $row['count'] > 0 ? "/subscribers?list={$row['id']}" : null);

    expect($table->toArray()['columnLinks'])->toBe([
        [],
        ['count' => '/subscribers?list=2'],
    ]);
});

it('sends no column links when no column has a url', function () {
    $table = TableBuilder::for([['id' => 1, 'count' => 3]]);
    $table->column('count');

    expect($table->toArray()['columnLinks'])->toBe([]);
});

it('passes the row model to the column url callable without extra queries', function () {
    Product::create(['name' => 'Chair', 'sku' => 'SKU-1']);
    Product::create(['name' => 'Table', 'sku' => 'SKU-2']);

    $table = TableBuilder::for(Product::query());
    $table->column('name', url: fn (Product $product): string => "/products/{$product->sku}");
    $table->toArray();

    DB::enableQueryLog();

    $payload = $table->toArray();

    expect(DB::getQueryLog())->toBe([])
        ->and($payload['columnLinks'])->toBe([
            ['name' => '/products/SKU-1'],
            ['name' => '/products/SKU-2'],
        ]);
});
