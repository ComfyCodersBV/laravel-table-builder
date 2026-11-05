<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use TranquilTools\TableBuilder\TableBuilder;

it('renders as a table by default', function () {
    $payload = TableBuilder::for([])->toArray();

    expect($payload['layout'])->toBe('table')
        ->and($payload['defaultLayout'])->toBe('table')
        ->and($payload['layoutToggle'])->toBeFalse();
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
