<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use TranquilTools\TableBuilder\AbstractTable;
use TranquilTools\TableBuilder\Components\Editable;
use TranquilTools\TableBuilder\TableBuilder;
use TranquilTools\TableBuilder\Tests\Fixtures\Product;

class InlineEditingPayloadTable extends AbstractTable
{
    public function authorizeEdit(Request $request, string $column): bool
    {
        return true;
    }

    public function for()
    {
        return Product::query()->orderBy('id');
    }

    public function configure(TableBuilder $table): void
    {
        $table
            ->column('name', editable: Editable::text()->can(fn (Product $product): bool => $product->name !== 'Locked'))
            ->column('is_active', editable: Editable::toggle())
            ->column('sku');
    }
}

class UnauthorizedInlineEditingPayloadTable extends InlineEditingPayloadTable
{
    public function authorizeEdit(Request $request, string $column): bool
    {
        return $column === 'is_active';
    }
}

class CollectionInlineEditingPayloadTable extends AbstractTable
{
    public function authorizeEdit(Request $request, string $column): bool
    {
        return true;
    }

    public function for()
    {
        return collect([
            [
                'id' => 1,
                'name' => 'Apple',
            ],
        ]);
    }

    public function configure(TableBuilder $table): void
    {
        $table->column('name', editable: Editable::text());
    }
}

beforeEach(function () {
    Product::query()
        ->create([
            'name' => 'Apple & Pear',
            'sku' => 'A',
        ]);

    Product::query()
        ->create([
            'name' => 'Locked',
            'sku' => 'L',
            'is_active' => false,
        ]);
});

it('sends the raw value of every cell the row may edit', function () {
    $payload = (new InlineEditingPayloadTable)->make()->toArray();

    expect($payload['inlineEdit']['url'])->toContain('/table/update-cell')
        ->and($payload['data'][0]['name'])->toBe('Apple &amp; Pear')
        ->and($payload['data'][0]['__editable'])->toBe([
            'name' => 'Apple & Pear',
            'is_active' => true,
        ])
        ->and($payload['data'][1]['__editable'])->toBe([
            'is_active' => false,
        ]);
});

it('leaves out the columns the table does not authorize', function () {
    $payload = (new UnauthorizedInlineEditingPayloadTable)->make()->toArray();

    expect($payload['data'][0]['__editable'])->toBe([
        'is_active' => true,
    ]);
});

it('offers no editing on a collection table', function () {
    $payload = (new CollectionInlineEditingPayloadTable)->make()->toArray();

    expect($payload['inlineEdit'])->toBeNull()
        ->and($payload['data'][0])->not->toHaveKey('__editable');
});

it('requires saveUsing for an editable column on a relationship', function () {
    TableBuilder::for(Product::query())->column('category.name', editable: Editable::text());
})->throws(InvalidArgumentException::class);

it('tells the renderer whether an editor may be emptied', function (Editable $editable, bool $nullable): void {
    expect($editable->toArray()['nullable'])->toBe($nullable);
})->with([
    'text' => [
        Editable::text(),
        true,
    ],
    'required text' => [
        Editable::text()->rules([
            'required',
            'max:10',
        ]),
        false,
    ],
    'required in a piped rule' => [
        Editable::number()->rules([
            'required|min:1',
        ]),
        false,
    ],
    'toggle' => [
        Editable::toggle(),
        false,
    ],
]);
