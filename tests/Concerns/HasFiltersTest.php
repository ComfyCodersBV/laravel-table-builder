<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use TranquilTools\TableBuilder\TableBuilder;

it('registers a select filter with a headline label', function () {
    $table = TableBuilder::for([]);
    $table->selectFilter('is_active', ['1' => 'Active']);

    expect($table->filters()->first()->label)->toBe('Is Active')
        ->and($table->hasFilters())->toBeTrue();
});

it('replaces a filter that is registered again under the same key', function () {
    $table = TableBuilder::for([]);
    $table->selectFilter('is_active', ['1' => 'Active'])
        ->selectFilter('is_active', ['0' => 'Inactive'], label: 'Status');

    expect($table->filters())->toHaveCount(1)
        ->and($table->filters()->first()->label)->toBe('Status');
});

it('takes the filter value from the query string', function () {
    $request = Request::create('/?filter[is_active]=0');

    $table = new TableBuilder([], $request);
    $table->selectFilter('is_active', ['0' => 'Inactive', '1' => 'Active']);

    expect($table->filters()->first()->value)->toBe('0')
        ->and($table->hasFiltersEnabled())->toBeTrue();
});

it('reads the filter value from a namespaced query parameter', function () {
    $request = Request::create('/?products_filter[is_active]=1&filter[is_active]=0');

    $table = new TableBuilder([], $request);
    $table->name('products')->selectFilter('is_active', ['0' => 'Inactive', '1' => 'Active']);

    expect($table->filters()->first()->value)->toBe('1');
});

it('keeps the default value when the query string has no filter', function () {
    $table = TableBuilder::for([]);
    $table->selectFilter('is_active', ['1' => 'Active'], defaultValue: '1');

    expect($table->filters()->first()->value)->toBe('1');
});

it('has no enabled filters without values', function () {
    $table = TableBuilder::for([]);
    $table->selectFilter('is_active', ['1' => 'Active']);

    expect($table->hasFiltersEnabled())->toBeFalse();
});

it('does not leak query values into the registered filters', function () {
    $request = Request::create('/?filter[is_active]=1');

    $table = new TableBuilder([], $request);
    $table->selectFilter('is_active', ['1' => 'Active']);

    $table->filters();

    expect($table->hasFiltersEnabled())->toBeTrue()
        ->and($table->filters()->first()->value)->toBe('1');
});

it('exposes a callback filter as a select in the payload', function () {
    $table = TableBuilder::for([]);
    $table->callbackFilter('cheap', ['yes' => 'Yes'], fn ($builder, $value) => $builder);

    expect($table->filters()->first()->toArray()['type'])->toBe('select')
        ->and($table->filters()->first()->callback)->toBeCallable();
});

it('refuses an option with a comma on a multiple filter', function (string $method) {
    $table = TableBuilder::for([]);

    $arguments = $method === 'callbackFilter'
        ? ['status', ['open,closed' => 'Open or closed'], fn ($builder, $value) => $builder]
        : ['status', ['open,closed' => 'Open or closed']];

    $table->{$method}(...$arguments, multiple: true);
})->with(['selectFilter', 'callbackFilter'])->throws(InvalidArgumentException::class);

it('allows an option with a comma on a single value filter', function () {
    $table = TableBuilder::for([]);
    $table->selectFilter('status', ['open,closed' => 'Open or closed']);

    expect($table->filters())->toHaveCount(1);
});

it('sends the presets of a multiple filter as option values next to its options', function (string $method) {
    $table = TableBuilder::for([]);

    $arguments = $method === 'callbackFilter'
        ? ['status', [1 => 'Open', 2 => 'Waiting', 7 => 'Review'], fn ($builder, $value) => $builder]
        : ['status', [1 => 'Open', 2 => 'Waiting', 7 => 'Review']];

    $table->{$method}(...$arguments, multiple: true, presets: [
        'Action needed' => [7, '1', 7],
        'All open' => [1, 2],
    ]);

    expect($table->filters()->first()->toArray()['presets'])->toBe([
        ['label' => 'Action needed', 'values' => ['7', '1']],
        ['label' => 'All open', 'values' => ['1', '2']],
    ]);
})->with(['selectFilter', 'callbackFilter']);

it('sends no presets on a filter without them', function () {
    $table = TableBuilder::for([]);
    $table->selectFilter('status', ['open' => 'Open'], multiple: true);

    expect($table->filters()->first()->toArray())->not->toHaveKey('presets');
});

it('refuses an invalid preset on a select filter', function (array $presets, bool $multiple) {
    TableBuilder::for([])->selectFilter('status', ['open' => 'Open', 'closed' => 'Closed'], multiple: $multiple, presets: $presets);
})->with([
    'presets without multiple' => [['Open' => ['open']], false],
    'a value that is not an option' => [['Open' => ['open', 'archived']], true],
    'a preset without values' => [['Open' => []], true],
    'a preset without a label' => [['' => ['open']], true],
])->throws(InvalidArgumentException::class);

it('marks a pinned filter in the payload', function (string $method, array $arguments) {
    $table = TableBuilder::for([]);
    $table->{$method}(...$arguments, pinned: true);

    expect($table->filters()->first()->toArray()['pinned'])->toBeTrue();
})->with([
    'select filter' => ['selectFilter', ['status', ['open' => 'Open']]],
    'callback filter' => ['callbackFilter', ['status', ['open' => 'Open'], fn ($builder, $value) => $builder]],
    'text filter' => ['textFilter', ['name']],
    'date filter' => ['dateFilter', ['created_at']],
    'date range filter' => ['dateRangeFilter', ['period']],
]);

it('sends no pinned key on a filter that is not pinned', function () {
    $table = TableBuilder::for([]);
    $table->selectFilter('status', ['open' => 'Open']);

    expect($table->filters()->first()->toArray())->not->toHaveKey('pinned');
});

it('sends a toggle filter as a select without a no filter option', function () {
    $table = TableBuilder::for([]);
    $table->toggleFilter('scope', ['all' => 'All bookings', 'without_subscription' => 'Without subscription'], fn ($builder, $value) => $builder, label: 'Scope');

    expect($table->filters()->first()->toArray())->toBe([
        'key' => 'scope',
        'label' => 'Scope',
        'options' => ['all' => 'All bookings', 'without_subscription' => 'Without subscription'],
        'optionList' => [
            ['value' => 'all', 'label' => 'All bookings'],
            ['value' => 'without_subscription', 'label' => 'Without subscription'],
        ],
        'value' => 'all',
        'type' => 'select',
        'multiple' => false,
        'toggle' => true,
        'defaultValue' => 'all',
    ]);
});

it('sends the default value of a toggle filter as a string after toggle', function () {
    $table = TableBuilder::for([]);
    $table->toggleFilter('year', [2025 => '2025', 2026 => '2026'], fn ($builder, $value) => $builder, defaultValue: 2026);

    $payload = $table->filters()->first()->toArray();

    expect($payload)->toHaveKey('defaultValue', '2026')
        ->and(array_keys($payload))->toBe([
            'key', 'label', 'options', 'optionList', 'value', 'type', 'multiple', 'toggle', 'defaultValue',
        ]);
});

it('sends no default value key on a filter that is not a toggle', function () {
    $table = TableBuilder::for([]);
    $table->selectFilter('status', ['open' => 'Open'], defaultValue: 'open');

    expect($table->filters()->first()->toArray())->not->toHaveKey('defaultValue');
});

it('sends no toggle key on a filter that is not a toggle', function () {
    $table = TableBuilder::for([]);
    $table->callbackFilter('status', ['open' => 'Open'], fn ($builder, $value) => $builder);

    expect($table->filters()->first()->toArray())->not->toHaveKey('toggle');
});

it('starts a toggle filter on its default value', function () {
    $table = TableBuilder::for([]);
    $table->toggleFilter('year', [2025 => '2025', 2026 => '2026'], fn ($builder, $value) => $builder, defaultValue: 2026);

    expect($table->filters()->first()->value)->toBe('2026');
});

it('falls back to the default value of a toggle filter for an unknown value', function (string $query) {
    $table = new TableBuilder([], Request::create("/?filter[scope]={$query}"));
    $table->toggleFilter('scope', ['all' => 'All', 'mine' => 'Mine'], fn ($builder, $value) => $builder, defaultValue: 'mine');

    expect($table->filters()->first()->value)->toBe('mine');
})->with([
    'an unknown value' => ['archived'],
    'an empty value' => [''],
]);

it('takes a known value of a toggle filter from the query string', function () {
    $table = new TableBuilder([], Request::create('/?filter[scope]=all'));
    $table->toggleFilter('scope', ['all' => 'All', 'mine' => 'Mine'], fn ($builder, $value) => $builder, defaultValue: 'mine');

    expect($table->filters()->first()->value)->toBe('all');
});

it('refuses an invalid toggle filter', function (array $options, int|string|null $defaultValue) {
    TableBuilder::for([])->toggleFilter('scope', $options, fn ($builder, $value) => $builder, defaultValue: $defaultValue);
})->with([
    'a single option' => [['all' => 'All'], null],
    'no options' => [[], null],
    'a default value that is not an option' => [['all' => 'All', 'mine' => 'Mine'], 'archived'],
])->throws(InvalidArgumentException::class);

it('takes a value of a toggle filter with integer options from the query string', function (string $query, string $expected) {
    $table = new TableBuilder([], Request::create("/?filter[year]={$query}"));
    $table->toggleFilter('year', [2025 => '2025', 2026 => '2026'], fn ($builder, $value) => $builder, defaultValue: 2026);

    expect($table->filters()->first()->value)->toBe($expected);
})->with([
    'a known value' => ['2025', '2025'],
    'a value with a leading zero' => ['02025', '2026'],
    'a decimal value' => ['2025.0', '2026'],
]);
