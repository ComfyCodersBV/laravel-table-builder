<?php

declare(strict_types=1);

use TranquilTools\TableBuilder\TableBuilder;

afterEach(function () {
    TableBuilder::defaultDensity('normal');
});

it('renders at normal density by default', function () {
    expect(TableBuilder::for([])->toArray()['density'])->toBe('normal');
});

it('renders compact when asked per table', function () {
    expect(TableBuilder::for([])->density('compact')->toArray()['density'])->toBe('compact');
});

it('applies the app wide density to every table and lets a table override it', function () {
    $createdBefore = TableBuilder::for([]);

    TableBuilder::defaultDensity('compact');

    expect($createdBefore->toArray()['density'])->toBe('compact')
        ->and(TableBuilder::for([])->toArray()['density'])->toBe('compact')
        ->and(TableBuilder::for([])->density('normal')->toArray()['density'])->toBe('normal');
});

it('refuses an unknown density', function () {
    TableBuilder::for([])->density('tight');
})->throws(InvalidArgumentException::class);

it('refuses an unknown app wide density', function () {
    TableBuilder::defaultDensity('tight');
})->throws(InvalidArgumentException::class);
