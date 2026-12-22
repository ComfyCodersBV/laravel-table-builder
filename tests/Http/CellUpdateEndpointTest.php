<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use TranquilTools\TableBuilder\AbstractTable;
use TranquilTools\TableBuilder\Components\Editable;
use TranquilTools\TableBuilder\TableBuilder;
use TranquilTools\TableBuilder\Tests\Fixtures\Product;

class CellEditProductsTable extends AbstractTable
{
    public function authorizeEdit(Request $request, string $column): bool
    {
        return true;
    }

    /**
     * @var array<int, array{0: Product, 1: mixed}>
     */
    public static array $saved = [];

    public function for()
    {
        return Product::query()->where('is_active', true);
    }

    public function configure(TableBuilder $table): void
    {
        $table
            ->column('name', editable: Editable::text()->rules([
                'required',
                'max:10',
            ]), as: fn (?string $name): string => strtoupper((string) $name))
            ->column('sku')
            ->column('category_id', editable: Editable::select([
                1 => 'Fruit',
                2 => 'Vegetables',
            ]))
            ->column('price', editable: Editable::number(min: 0, max: 1000))
            ->column('is_active', editable: Editable::toggle())
            ->column('sort_order', editable: Editable::number(decimals: 2)->saveUsing(function (Product $product, mixed $value): void {
                static::$saved[] = [
                    $product,
                    $value,
                ];
            }))
            ->column('released_on', editable: Editable::checkbox()->can(fn (Product $product): bool => $product->name !== 'Locked'));
    }
}

class ForbiddenCellEditProductsTable extends CellEditProductsTable
{
    public function authorizeEdit(Request $request, string $column): bool
    {
        return $column !== 'name';
    }
}

class UnguardedCellEditProductsTable extends AbstractTable
{
    public function for()
    {
        return Product::query();
    }

    public function configure(TableBuilder $table): void
    {
        $table->column('name', editable: Editable::text());
    }
}

class BaseQueryCellEditTable extends AbstractTable
{
    public function authorizeEdit(Request $request, string $column): bool
    {
        return true;
    }

    public function for()
    {
        return DB::table('products');
    }

    public function configure(TableBuilder $table): void
    {
        $table->column('name', editable: Editable::text());
    }
}

function cellUpdateUrl(string $tableClass): string
{
    return URL::signedRoute('table.update-cell', [
        'table' => base64_encode($tableClass),
    ]);
}

beforeEach(function () {
    CellEditProductsTable::$saved = [];

    $this->apple = Product::query()
        ->create([
            'name' => 'Apple',
            'sku' => 'A',
            'price' => 10,
        ]);

    $this->locked = Product::query()
        ->create([
            'name' => 'Locked',
            'sku' => 'L',
        ]);

    $this->inactive = Product::query()
        ->create([
            'name' => 'Inactive',
            'sku' => 'I',
            'is_active' => false,
        ]);
});

it('saves a text cell and answers the new value and display', function () {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'name',
        'value' => 'Pear',
    ])
        ->assertOk()
        ->assertExactJson([
            'updated' => true,
            'value' => 'Pear',
            'display' => 'PEAR',
            'editable' => true,
        ]);

    expect($this->apple->refresh()->name)->toBe('Pear');
});

it('rejects a text value that breaks the column rules', function (mixed $value) {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'name',
        'value' => $value,
    ])->assertJsonValidationErrors('value');

    expect($this->apple->refresh()->name)->toBe('Apple');
})->with([
    'empty' => '',
    'too long' => 'Pineapple juice',
]);

it('stores the option key of a select cell', function () {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'category_id',
        'value' => '2',
    ])->assertOk();

    expect($this->apple->refresh()->category_id)->toBe(2);
});

it('rejects a select value that is not an option', function () {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'category_id',
        'value' => '3',
    ])->assertJsonValidationErrors('value');
});

it('rejects a number outside its bounds or with too many decimals', function (string $column, mixed $value) {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => $column,
        'value' => $value,
    ])->assertJsonValidationErrors('value');

    expect(CellEditProductsTable::$saved)->toBe([])
        ->and($this->apple->refresh()->price)->toBe(10);
})->with([
    'below the minimum' => ['price', -1],
    'above the maximum' => ['price', 1001],
    'a decimal in an integer' => ['price', 1.5],
    'not a number' => ['price', 'ten'],
    'three decimals' => ['sort_order', 1.234],
]);

it('saves an integer within its bounds', function () {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'price',
        'value' => '1000',
    ])->assertOk()->assertJson([
        'value' => 1000,
    ]);

    expect($this->apple->refresh()->price)->toBe(1000);
});

it('saves a toggle as a boolean', function () {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'is_active',
        'value' => false,
    ])->assertOk();

    expect($this->apple->refresh()->is_active)->toBeFalse();
});

it('rejects a checkbox value that is not a boolean', function () {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'released_on',
        'value' => 'yes',
    ])->assertJsonValidationErrors('value');
});

it('hands a decimal to saveUsing instead of saving the column', function () {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'sort_order',
        'value' => '12.5',
    ])->assertOk();

    expect(CellEditProductsTable::$saved)->toHaveCount(1)
        ->and(CellEditProductsTable::$saved[0][0]->is($this->apple))->toBeTrue()
        ->and(CellEditProductsTable::$saved[0][1])->toBe(12.5)
        ->and($this->apple->refresh()->sort_order)->toBe(0);
});

it('answers 403 when the table does not authorize editing the column', function () {
    $this->postJson(cellUpdateUrl(ForbiddenCellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'name',
        'value' => 'Pear',
    ])->assertForbidden();

    expect($this->apple->refresh()->name)->toBe('Apple');
});

it('answers 403 when the table does not override authorizeEdit', function () {
    $this->postJson(cellUpdateUrl(UnguardedCellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'name',
        'value' => 'Pear',
    ])->assertForbidden();

    expect($this->apple->refresh()->name)->toBe('Apple');
});

it('answers 403 when the column may not be edited on that row', function () {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->locked->id,
        'column' => 'released_on',
        'value' => true,
    ])->assertForbidden();
});

it('answers 404 for a row outside the query of the table', function () {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->inactive->id,
        'column' => 'name',
        'value' => 'Pear',
    ])->assertNotFound();

    expect($this->inactive->refresh()->name)->toBe('Inactive');
});

it('answers 404 for a column that is not editable', function () {
    $this->postJson(cellUpdateUrl(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'sku',
        'value' => 'B',
    ])->assertNotFound();

    expect($this->apple->refresh()->sku)->toBe('A');
});

it('rejects an unsigned request', function () {
    $this->postJson('/table/update-cell?table='.base64_encode(CellEditProductsTable::class), [
        'id' => $this->apple->id,
        'column' => 'name',
        'value' => 'Pear',
    ])->assertForbidden();
});

it('redirects back for a request that does not expect json', function () {
    $this->from('/products')
        ->post(cellUpdateUrl(CellEditProductsTable::class), [
            'id' => $this->apple->id,
            'column' => 'name',
            'value' => 'Pear',
        ])
        ->assertRedirect('/products');

    expect($this->apple->refresh()->name)->toBe('Pear');
});

it('updates a row of a table built on a base query', function () {
    $this->postJson(cellUpdateUrl(BaseQueryCellEditTable::class), [
        'id' => $this->inactive->id,
        'column' => 'name',
        'value' => 'Plum',
    ])->assertOk()->assertJson([
        'value' => 'Plum',
    ]);

    expect($this->inactive->refresh()->name)->toBe('Plum');
});

it('refuses to edit a cell of a collection table', function () {
    TableBuilder::for(collect([
        [
            'id' => 1,
            'name' => 'Apple',
        ],
    ]))
        ->column('name', editable: Editable::text())
        ->updateCell(1, 'name', 'Pear');
})->throws(LogicException::class);
