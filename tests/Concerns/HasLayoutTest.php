<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use TranquilTools\TableBuilder\TableBuilder;

it('renders as a table by default', function () {
    $payload = TableBuilder::for([])->toArray();

    expect($payload['layout'])->toBe('table')
        ->and($payload['defaultLayout'])->toBe('table')
        ->and($payload['layoutToggle'])->toBeFalse()
        ->and($payload['gridBelow'])->toBeNull();
});

it('renders as a grid', function () {
    $payload = TableBuilder::for([])->grid()->toArray();

    expect($payload['layout'])->toBe('grid')
        ->and($payload['defaultLayout'])->toBe('grid');
});

it('rejects an unknown layout', function () {
    TableBuilder::for([])->layout('cards');
})->throws(InvalidArgumentException::class);

it('reads the layout the user chose from the query when the toggle is on', function () {
    $table = new TableBuilder([], Request::create('/?products_layout=grid'));
    $table->name('products')->layoutToggle();

    $payload = $table->toArray();

    expect($payload['layout'])->toBe('grid')
        ->and($payload['defaultLayout'])->toBe('table')
        ->and($payload['layoutToggle'])->toBeTrue()
        ->and($payload['queryKeys']['layout'])->toBe('products_layout');
});

it('ignores the layout query without the toggle', function () {
    $table = new TableBuilder([], Request::create('/?layout=grid'));

    expect($table->toArray()['layout'])->toBe('table');
});

it('ignores an invalid layout in the query', function () {
    $table = new TableBuilder([], Request::create('/?layout=cards'));
    $table->grid()->layoutToggle();

    expect($table->toArray()['layout'])->toBe('grid');
});

it('renders as tiles below a breakpoint', function () {
    $payload = TableBuilder::for([])->gridBelow('md')->toArray();

    expect($payload['gridBelow'])->toBe('md')
        ->and($payload['layout'])->toBe('table')
        ->and($payload['defaultLayout'])->toBe('table');
});

it('turns the breakpoint grid off again', function () {
    $payload = TableBuilder::for([])->gridBelow('md')->gridBelow(null)->toArray();

    expect($payload['gridBelow'])->toBeNull();
});

it('rejects an unknown breakpoint for the grid', function () {
    TableBuilder::for([])->gridBelow('phone');
})->throws(InvalidArgumentException::class);

it('renders as a spreadsheet', function (): void {
    $payload = TableBuilder::for([])->spreadsheet()->stickyFirstColumn()->toArray();

    expect($payload['layout'])->toBe('spreadsheet')
        ->and($payload['defaultLayout'])->toBe('spreadsheet')
        ->and($payload['stickyFirstColumn'])->toBeTrue()
        ->and($payload['layouts'])->toBe([]);
});

it('offers the table and grid layouts on a plain toggle', function (): void {
    $payload = TableBuilder::for([])->layoutToggle()->toArray();

    expect($payload['layouts'])->toBe([
        'table',
        'grid',
    ]);
});

it('reads only the layouts of the toggle from the query', function (string $requested, string $expected): void {
    $table = new TableBuilder([], Request::create("/?layout={$requested}"));
    $table->layoutToggle([
        'table',
        'spreadsheet',
    ]);

    $payload = $table->toArray();

    expect($payload['layout'])->toBe($expected)
        ->and($payload['layouts'])->toBe([
            'table',
            'spreadsheet',
        ]);
})->with([
    'a toggle layout' => [
        'spreadsheet',
        'spreadsheet',
    ],
    'a layout outside the toggle' => [
        'grid',
        'table',
    ],
]);

it('keeps the default layout on the toggle', function (): void {
    $table = new TableBuilder([], Request::create('/?layout=spreadsheet'));
    $table->spreadsheet()->layoutToggle();

    $payload = $table->toArray();

    expect($payload['layout'])->toBe('spreadsheet')
        ->and($payload['layouts'])->toBe([
            'spreadsheet',
            'table',
            'grid',
        ]);
});

it('rejects a toggle with an unknown layout or a single layout', function (array $layouts): void {
    TableBuilder::for([])->layoutToggle($layouts);
})->throws(InvalidArgumentException::class)->with([
    'unknown' => [
        [
            'table',
            'cards',
        ],
    ],
    'single' => [
        [
            'table',
            'table',
        ],
    ],
]);
