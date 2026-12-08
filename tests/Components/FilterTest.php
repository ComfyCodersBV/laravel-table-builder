<?php

declare(strict_types=1);

use TranquilTools\TableBuilder\Components\Filter;

function filter(array $overrides = []): Filter
{
    return new Filter(...array_merge([
        'key' => 'is_active',
        'label' => 'Is Active',
        'options' => ['1' => 'Active', '0' => 'Inactive'],
        'value' => null,
        'noFilterOption' => true,
        'noFilterOptionLabel' => '-',
        'type' => 'select',
    ], $overrides));
}

it('knows whether it has a value', function () {
    expect(filter()->hasValue())->toBeFalse()
        ->and(filter(['value' => '0'])->hasValue())->toBeTrue();
});

it('treats an empty string as a value', function () {
    expect(filter(['value' => ''])->hasValue())->toBeTrue();
});

it('prepends the no filter option', function () {
    expect(filter()->options())->toBe([
        '' => '-',
        '1' => 'Active',
        '0' => 'Inactive',
    ]);
});

it('leaves the options alone without a no filter option', function () {
    expect(filter(['noFilterOption' => false])->options())->toBe([
        '1' => 'Active',
        '0' => 'Inactive',
    ]);
});

it('exposes the prepended options in the payload', function () {
    expect(filter()->toArray()['options'])->toHaveKey('');
});

it('sends the options as an ordered list with the no filter option first', function () {
    $filter = filter(['options' => [2 => 'Company B', 1 => 'Company A', 10 => 'Company C']]);

    expect($filter->toArray()['optionList'])->toBe([
        ['value' => '', 'label' => '-'],
        ['value' => '2', 'label' => 'Company B'],
        ['value' => '1', 'label' => 'Company A'],
        ['value' => '10', 'label' => 'Company C'],
    ]);
});

it('clones every property', function () {
    $original = filter(['value' => '1']);
    $clone = $original->clone();

    expect($clone)->not->toBe($original)
        ->and($clone->value)->toBe('1')
        ->and($clone->options)->toBe($original->options);
});

it('tells the renderer whether a filter takes multiple values', function () {
    expect(filter()->toArray()['multiple'])->toBeFalse()
        ->and(filter(['multiple' => true])->toArray()['multiple'])->toBeTrue();
});

it('splits a multiple value into the known values only', function () {
    $filter = filter([
        'options' => [1 => 'Active', 0 => 'Inactive'],
        'value' => ' 1, 2,,1 ,0',
        'multiple' => true,
    ]);

    expect($filter->selectedValues())->toBe(['1', '0']);
});
