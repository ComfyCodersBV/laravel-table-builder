<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use TranquilTools\TableBuilder\TableBuilder;
use TranquilTools\TableBuilder\Tests\Fixtures\Product;

it('resolves the row actions for every row', function () {
    $table = TableBuilder::for([
        ['id' => 1, 'name' => 'First'],
        ['id' => 2, 'name' => 'Second'],
    ]);

    $table
        ->column('name')
        ->rowAction('Edit', url: fn (array $row) => "/items/{$row['id']}/edit")
        ->rowAction('Delete', url: fn (array $row) => "/items/{$row['id']}", method: 'DELETE', confirm: 'Sure?', variant: 'destructive');

    expect($table->toArray()['rowActions'])->toBe([
        [
            ['key' => 'edit', 'label' => 'Edit', 'url' => '/items/1/edit', 'method' => 'get', 'confirm' => null, 'variant' => 'outline', 'disabled' => false, 'disabledReason' => null, 'rowKey' => 1],
            ['key' => 'delete', 'label' => 'Delete', 'url' => '/items/1', 'method' => 'delete', 'confirm' => 'Sure?', 'variant' => 'destructive', 'disabled' => false, 'disabledReason' => null, 'rowKey' => 1],
        ],
        [
            ['key' => 'edit', 'label' => 'Edit', 'url' => '/items/2/edit', 'method' => 'get', 'confirm' => null, 'variant' => 'outline', 'disabled' => false, 'disabledReason' => null, 'rowKey' => 2],
            ['key' => 'delete', 'label' => 'Delete', 'url' => '/items/2', 'method' => 'delete', 'confirm' => 'Sure?', 'variant' => 'destructive', 'disabled' => false, 'disabledReason' => null, 'rowKey' => 2],
        ],
    ]);
});

it('leaves out an action that is not visible for a row', function () {
    $table = TableBuilder::for([
        ['id' => 1, 'locked' => false],
        ['id' => 2, 'locked' => true],
    ]);

    $table->rowAction('Edit', url: '/edit', visible: fn (array $row) => ! $row['locked']);

    $rowActions = $table->toArray()['rowActions'];

    expect($rowActions[0])->toHaveCount(1)
        ->and($rowActions[1])->toBe([]);
});

it('leaves out an action whose url resolves to null', function () {
    $table = TableBuilder::for([['id' => 1]]);

    $table->rowAction('Edit', url: fn () => null);

    expect($table->toArray()['rowActions'])->toBe([[]]);
});

it('disables an action with a reason', function () {
    $table = TableBuilder::for([
        ['id' => 1, 'units' => 0],
        ['id' => 2, 'units' => 3],
    ]);

    $table->rowAction('Delete', url: '/delete', method: 'delete', disabled: fn (array $row) => $row['units'] > 0 ? 'Still has units' : false);

    $rowActions = $table->toArray()['rowActions'];

    expect($rowActions[0][0]['disabled'])->toBeFalse()
        ->and($rowActions[0][0]['disabledReason'])->toBeNull()
        ->and($rowActions[1][0]['disabled'])->toBeTrue()
        ->and($rowActions[1][0]['disabledReason'])->toBe('Still has units');
});

it('disables an action without a reason', function () {
    $table = TableBuilder::for([['id' => 1]]);

    $table->rowAction('Delete', url: '/delete', disabled: true);

    expect($table->toArray()['rowActions'][0][0])
        ->toMatchArray(['disabled' => true, 'disabledReason' => null]);
});

it('resolves a named route with the row as parameter', function () {
    Route::get('products/{product}/edit', fn () => '')->name('products.edit');
    app('router')->getRoutes()->refreshNameLookups();

    $product = Product::create(['name' => 'Chair', 'sku' => 'AAA-1']);

    $table = TableBuilder::for(Product::query());

    $table->column('name')->rowAction('Edit', route: 'products.edit');

    expect($table->toArray()['rowActions'][0][0]['url'])->toEndWith("/products/{$product->id}/edit");
});

it('rejects an action without url or route', function () {
    TableBuilder::for([])->rowAction('Edit');
})->throws(InvalidArgumentException::class);

it('rejects an unknown method', function () {
    TableBuilder::for([])->rowAction('Edit', url: '/edit', method: 'options');
})->throws(InvalidArgumentException::class);

it('sends no row actions when none are defined', function () {
    $table = TableBuilder::for([['id' => 1]]);

    expect($table->toArray()['rowActions'])->toBe([]);
});

it('passes the model to the callbacks of a query table', function () {
    Product::create(['name' => 'Chair', 'sku' => 'AAA-1']);

    $table = TableBuilder::for(Product::query());

    $table->column('name')->rowAction('Edit', url: fn (Product $product) => "/products/{$product->id}");

    expect($table->toArray()['rowActions'][0][0]['url'])->toBe('/products/1');
});

it('marks a download action and keeps the payload of other actions unchanged', function () {
    $table = TableBuilder::for([['id' => 1]]);

    $table
        ->rowAction('Edit', url: '/edit')
        ->rowAction('PDF', url: fn (array $row) => "/items/{$row['id']}/pdf", download: true)
        ->rowAction('CSV', url: '/export.csv', download: 'items.csv');

    [$edit, $pdf, $csv] = $table->toArray()['rowActions'][0];

    expect($edit)->not->toHaveKey('download')
        ->and($pdf['download'])->toBeTrue()
        ->and($pdf['url'])->toBe('/items/1/pdf')
        ->and($csv['download'])->toBe('items.csv');
});

it('refuses a download action with another method than get', function () {
    TableBuilder::for([])->rowAction('PDF', url: '/pdf', method: 'post', download: true);
})->throws(InvalidArgumentException::class);

it('marks an action that opens in a new tab and keeps the payload of other actions unchanged', function () {
    $table = TableBuilder::for([['id' => 1]]);

    $table
        ->rowAction('Edit', url: '/edit')
        ->rowAction('Preview', url: fn (array $row) => "/items/{$row['id']}/preview", newTab: true);

    [$edit, $preview] = $table->toArray()['rowActions'][0];

    expect($edit)->not->toHaveKey('newTab')
        ->and($preview['newTab'])->toBeTrue()
        ->and($preview['url'])->toBe('/items/1/preview')
        ->and($preview['method'])->toBe('get');
});

it('refuses a new tab action with another method than get', function () {
    TableBuilder::for([])->rowAction('Preview', url: '/preview', method: 'post', newTab: true);
})->throws(InvalidArgumentException::class, 'can only open in a new tab with the get method');

it('treats an empty download name on a new tab action as no download', function () {
    $table = TableBuilder::for([['id' => 1]])->rowAction('Preview', url: '/preview', download: '', newTab: true);

    expect($table->toArray()['rowActions'][0][0])->not->toHaveKey('download')
        ->and($table->toArray()['rowActions'][0][0]['newTab'])->toBeTrue();
});

it('refuses an action that both downloads and opens in a new tab', function () {
    TableBuilder::for([])->rowAction('PDF', url: '/pdf', download: true, newTab: true);
})->throws(InvalidArgumentException::class, 'cannot both download and open in a new tab');

it('sends only the visit options that are set and leaves them out of other actions', function () {
    $table = TableBuilder::for([['id' => 1]]);

    $table
        ->rowAction('Edit', url: '/edit')
        ->rowAction('Call', url: fn (array $row) => "/contacts?call={$row['id']}", replace: true, preserveState: true, preserveScroll: true)
        ->rowAction('Refresh', url: '/refresh', method: 'post', preserveScroll: false, only: ['contacts', 'flash']);

    [$edit, $call, $refresh] = $table->toArray()['rowActions'][0];

    expect($edit)->not->toHaveKey('visit')
        ->and($call['visit'])->toBe([
            'replace' => true,
            'preserveState' => true,
            'preserveScroll' => true,
        ])
        ->and($call['url'])->toBe('/contacts?call=1')
        ->and($refresh['visit'])->toBe([
            'preserveScroll' => false,
            'only' => ['contacts', 'flash'],
        ]);
});

it('leaves an empty only list out of the visit options', function () {
    $table = TableBuilder::for([['id' => 1]])->rowAction('Edit', url: '/edit', only: []);

    expect($table->toArray()['rowActions'][0][0])->not->toHaveKey('visit');
});

it('refuses visit options on an action that opens in a new tab', function () {
    TableBuilder::for([])->rowAction('Preview', url: '/preview', newTab: true, replace: true);
})->throws(InvalidArgumentException::class, 'cannot take visit options when it downloads or opens in a new tab');

it('refuses visit options on a download action', function () {
    TableBuilder::for([])->rowAction('PDF', url: '/pdf', download: 'invoice.pdf', preserveScroll: true);
})->throws(InvalidArgumentException::class, 'cannot take visit options when it downloads or opens in a new tab');

it('resolves a confirm closure per row', function () {
    $table = TableBuilder::for([
        ['id' => 1, 'name' => 'Claude'],
        ['id' => 2, 'name' => 'ChatGPT'],
    ]);

    $table->rowAction('Disconnect', url: '/disconnect', method: 'delete', confirm: fn (array $row) => "Disconnect {$row['name']}?");

    $rowActions = $table->toArray()['rowActions'];

    expect($rowActions[0][0]['confirm'])->toBe('Disconnect Claude?')
        ->and($rowActions[1][0]['confirm'])->toBe('Disconnect ChatGPT?');
});

it('asks no confirmation for a row whose confirm closure returns nothing', function () {
    $table = TableBuilder::for([
        ['id' => 1, 'connected' => true],
        ['id' => 2, 'connected' => false],
    ]);

    $table->rowAction('Disconnect', url: '/disconnect', confirm: fn (array $row) => $row['connected'] ? 'Sure?' : '');

    $rowActions = $table->toArray()['rowActions'];

    expect($rowActions[0][0]['confirm'])->toBe('Sure?')
        ->and($rowActions[1][0]['confirm'])->toBeNull();
});

it('passes the model to the confirm closure of a query table', function () {
    Product::create(['name' => 'Chair', 'sku' => 'AAA-1']);

    $table = TableBuilder::for(Product::query());

    $table->column('name')->rowAction('Delete', url: '/delete', method: 'delete', confirm: fn (Product $product) => "Delete {$product->name}?");

    expect($table->toArray()['rowActions'][0][0]['confirm'])->toBe('Delete Chair?');
});

it('sends the icon of an action', function () {
    $table = TableBuilder::for([['id' => 1]]);

    $table->rowAction('Enable', url: '/enable', method: 'put', icon: 'power');

    expect($table->toArray()['rowActions'][0][0]['icon'])->toBe('power');
});

it('sends no icon key for an action without an icon', function () {
    $table = TableBuilder::for([['id' => 1]]);

    $table->rowAction('Edit', url: '/edit', icon: '');

    expect($table->toArray()['rowActions'][0][0])->not->toHaveKey('icon');
});

it('resolves an icon closure per row', function () {
    $table = TableBuilder::for([
        ['id' => 1, 'enabled' => true],
        ['id' => 2, 'enabled' => false],
        ['id' => 3, 'enabled' => null],
    ]);

    $table->rowAction('Toggle', url: '/toggle', method: 'put', icon: fn (array $row): ?string => match ($row['enabled']) {
        true => 'power-off',
        false => 'power',
        null => null,
    });

    $rowActions = $table->toArray()['rowActions'];

    expect($rowActions[0][0]['icon'])->toBe('power-off')
        ->and($rowActions[1][0]['icon'])->toBe('power')
        ->and($rowActions[2][0])->not->toHaveKey('icon');
});

it('marks an action with an icon as icon only', function () {
    $table = TableBuilder::for([['id' => 1]]);

    $table
        ->rowAction('Edit', url: '/edit', icon: 'pencil', iconOnly: true)
        ->rowAction('Show', url: '/show', icon: 'eye');

    [$edit, $show] = $table->toArray()['rowActions'][0];

    expect($edit['iconOnly'])->toBeTrue()
        ->and($show)->not->toHaveKey('iconOnly');
});

it('makes every action with an icon icon only from the table default', function () {
    $table = TableBuilder::for([['id' => 1]]);

    $table
        ->rowActionsIconOnly()
        ->rowAction('Edit', url: '/edit', icon: 'pencil')
        ->rowAction('Show', url: '/show', icon: 'eye', iconOnly: false)
        ->rowAction('Archive', url: '/archive');

    [$edit, $show, $archive] = $table->toArray()['rowActions'][0];

    expect($edit['iconOnly'])->toBeTrue()
        ->and($show)->not->toHaveKey('iconOnly')
        ->and($archive)->not->toHaveKey('iconOnly');
});

it('keeps the label of an icon only action whose icon closure returns nothing', function () {
    $table = TableBuilder::for([
        ['id' => 1, 'enabled' => true],
        ['id' => 2, 'enabled' => false],
    ]);

    $table->rowAction('Toggle', url: '/toggle', icon: fn (array $row): ?string => $row['enabled'] ? 'power-off' : null, iconOnly: true);

    $rowActions = $table->toArray()['rowActions'];

    expect($rowActions[0][0]['iconOnly'])->toBeTrue()
        ->and($rowActions[1][0])->not->toHaveKey('iconOnly');
});

describe('global row action defaults', function () {
    afterEach(function () {
        TableBuilder::defaultRowActionsIconOnly(false);
        TableBuilder::defaultRowActionIcons([]);
    });

    it('makes the actions with an icon icon only on every table', function () {
        TableBuilder::defaultRowActionsIconOnly();

        $table = TableBuilder::for([['id' => 1]])
            ->rowAction('Edit', url: '/edit', icon: 'pencil');

        $other = TableBuilder::for([['id' => 1]])
            ->rowActionsIconOnly(false)
            ->rowAction('Edit', url: '/edit', icon: 'pencil');

        expect($table->toArray()['rowActions'][0][0]['iconOnly'])->toBeTrue()
            ->and($other->toArray()['rowActions'][0][0])->not->toHaveKey('iconOnly');
    });

    it('gives the edit and delete actions their default icons', function () {
        TableBuilder::defaultRowActionIcons();

        $table = TableBuilder::for([['id' => 1]])
            ->rowAction('Edit', url: '/edit')
            ->rowAction('Verwijderen', url: '/delete', method: 'delete')
            ->rowAction('Show', url: '/show')
            ->rowAction('Delete', url: '/archive', icon: 'archive');

        [$edit, $remove, $show, $archive] = $table->toArray()['rowActions'][0];

        expect($edit['icon'])->toBe('pencil')
            ->and($remove['icon'])->toBe('trash-2')
            ->and($show)->not->toHaveKey('icon')
            ->and($archive['icon'])->toBe('archive');
    });

    it('matches the default icons on the action key', function () {
        TableBuilder::defaultRowActionIcons([
            'bewerken' => 'pencil',
        ]);
        TableBuilder::defaultRowActionsIconOnly();

        $action = TableBuilder::for([['id' => 1]])
            ->rowAction('Bewerken', url: '/edit')
            ->toArray()['rowActions'][0][0];

        expect($action['icon'])->toBe('pencil')
            ->and($action['iconOnly'])->toBeTrue();
    });

    it('leaves the actions untouched without global defaults', function () {
        $action = TableBuilder::for([['id' => 1]])
            ->rowAction('Edit', url: '/edit')
            ->toArray()['rowActions'][0][0];

        expect($action)->not->toHaveKey('icon')
            ->and($action)->not->toHaveKey('iconOnly');
    });
});

it('tags every row action with the key of its row', function () {
    $product = Product::create(['name' => 'Chair', 'sku' => 'AAA-1']);

    $table = TableBuilder::for(Product::query());
    $table->rowAction('Edit', url: '/edit');

    $payload = $table->toArray();

    expect($payload['rowActions'][0][0]['rowKey'])->toBe($product->id)
        ->and($payload['rowActions'][0][0]['rowKey'])->toBe($payload['data'][0]['__key']);
});

it('tags row actions with the configured row key', function () {
    $table = TableBuilder::for([
        ['sku' => 'A-1'],
        ['sku' => 'B-2'],
    ]);

    $table->rowKey('sku')->rowAction('Edit', url: '/edit');

    expect(array_map(fn (array $actions): mixed => $actions[0]['rowKey'], $table->toArray()['rowActions']))
        ->toBe(['A-1', 'B-2']);
});

it('leaves the row key out of the actions of a row without one', function () {
    $table = TableBuilder::for([['name' => 'No key']]);

    $table->rowAction('Edit', url: '/edit');

    expect($table->toArray()['rowActions'][0][0])->not->toHaveKey('rowKey');
});
