<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use TranquilTools\TableBuilder\AbstractTable;
use TranquilTools\TableBuilder\Components\Editable;
use TranquilTools\TableBuilder\TableBuilder;
use TranquilTools\TableBuilder\Tests\Fixtures\Product;
use TranquilTools\TableBuilder\Tests\Fixtures\Ticket;

class BatchEditProductsTable extends AbstractTable
{
    public function authorizeEdit(Request $request, string $column): bool
    {
        return true;
    }

    public function for(): Builder
    {
        return Product::query()
            ->where('is_active', true);
    }

    public function configure(TableBuilder $table): void
    {
        $table
            ->column('name', editable: Editable::text()
                ->rules([
                    'required',
                    'max:10',
                ])
                ->can(fn (Product $product): bool => $product->sku !== 'L'))
            ->column('sku')
            ->column('price', editable: Editable::number(min: 0, max: 1000))
            ->column('sort_order', editable: Editable::number()->saveUsing(function (Product $product, mixed $value): void {
                if ($value === 13) {
                    throw new RuntimeException('Unlucky number.');
                }

                $product->forceFill([
                    'sort_order' => $value,
                ])->save();
            }));
    }
}

class PriceOnlyBatchEditProductsTable extends BatchEditProductsTable
{
    public function authorizeEdit(Request $request, string $column): bool
    {
        return $column === 'price';
    }
}

class UnguardedBatchEditProductsTable extends AbstractTable
{
    public function for(): Builder
    {
        return Product::query();
    }

    public function configure(TableBuilder $table): void
    {
        $table->column('name', editable: Editable::text());
    }
}

class UuidBatchEditTicketsTable extends AbstractTable
{
    public function authorizeEdit(Request $request, string $column): bool
    {
        return true;
    }

    public function for(): Builder
    {
        return Ticket::query();
    }

    public function configure(TableBuilder $table): void
    {
        $table->column('title', editable: Editable::text());
    }
}

function cellsUpdateUrl(string $tableClass): string
{
    return URL::signedRoute('table.update-cells', [
        'table' => base64_encode($tableClass),
    ]);
}

beforeEach(function (): void {
    $this->apple = Product::query()
        ->create([
            'name' => 'Apple',
            'sku' => 'A',
            'price' => 10,
        ]);

    $this->pear = Product::query()
        ->create([
            'name' => 'Pear',
            'sku' => 'P',
            'price' => 20,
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

it('saves every cell of the batch and answers each new value and display', function (): void {
    $this->postJson(cellsUpdateUrl(BatchEditProductsTable::class), [
        'changes' => [
            [
                'id' => $this->apple->id,
                'column' => 'name',
                'value' => 'Plum',
            ],
            [
                'id' => $this->apple->id,
                'column' => 'price',
                'value' => '15',
            ],
            [
                'id' => $this->pear->id,
                'column' => 'name',
                'value' => 'Fig',
            ],
        ],
    ])
        ->assertOk()
        ->assertExactJson([
            'updated' => true,
            'cells' => [
                [
                    'id' => $this->apple->id,
                    'column' => 'name',
                    'value' => 'Plum',
                    'display' => 'Plum',
                    'editable' => true,
                ],
                [
                    'id' => $this->apple->id,
                    'column' => 'price',
                    'value' => 15,
                    'display' => 15,
                    'editable' => true,
                ],
                [
                    'id' => $this->pear->id,
                    'column' => 'name',
                    'value' => 'Fig',
                    'display' => 'Fig',
                    'editable' => true,
                ],
            ],
        ]);

    expect($this->apple->refresh()->only('name', 'price'))->toBe([
        'name' => 'Plum',
        'price' => 15,
    ])
        ->and($this->pear->refresh()->name)->toBe('Fig');
});

it('saves nothing and answers 422 per index when one cell is invalid', function (): void {
    $this->postJson(cellsUpdateUrl(BatchEditProductsTable::class), [
        'changes' => [
            [
                'id' => $this->apple->id,
                'column' => 'name',
                'value' => 'Plum',
            ],
            [
                'id' => $this->pear->id,
                'column' => 'price',
                'value' => 'twenty',
            ],
            [
                'id' => $this->pear->id,
                'column' => 'name',
                'value' => '',
            ],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'changes.1.value',
            'changes.2.value',
        ])
        ->assertJsonMissingValidationErrors('changes.0.value');

    expect($this->apple->refresh()->name)->toBe('Apple')
        ->and($this->pear->refresh()->price)->toBe(20);
});

it('marks a row the column may not be edited on and a row outside the query per index', function (): void {
    $this->postJson(cellsUpdateUrl(BatchEditProductsTable::class), [
        'changes' => [
            [
                'id' => $this->apple->id,
                'column' => 'name',
                'value' => 'Plum',
            ],
            [
                'id' => $this->locked->id,
                'column' => 'name',
                'value' => 'Open',
            ],
            [
                'id' => $this->inactive->id,
                'column' => 'name',
                'value' => 'Active',
            ],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors', [
            'changes.1.value' => [
                'You may not change this value.',
            ],
            'changes.2.value' => [
                'This row no longer exists or is out of reach.',
            ],
        ]);

    expect($this->apple->refresh()->name)->toBe('Apple')
        ->and($this->locked->refresh()->name)->toBe('Locked')
        ->and($this->inactive->refresh()->name)->toBe('Inactive');
});

it('rolls back the cells already saved when a later save fails', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->postJson(cellsUpdateUrl(BatchEditProductsTable::class), [
        'changes' => [
            [
                'id' => $this->apple->id,
                'column' => 'sort_order',
                'value' => 7,
            ],
            [
                'id' => $this->pear->id,
                'column' => 'sort_order',
                'value' => 13,
            ],
        ],
    ]))->toThrow(RuntimeException::class, 'Unlucky number.');

    expect($this->apple->refresh()->sort_order)->toBe(0)
        ->and($this->pear->refresh()->sort_order)->toBe(0);
});

it('answers 403 when the table does not authorize one of the columns', function (): void {
    $this->postJson(cellsUpdateUrl(PriceOnlyBatchEditProductsTable::class), [
        'changes' => [
            [
                'id' => $this->apple->id,
                'column' => 'price',
                'value' => 30,
            ],
            [
                'id' => $this->apple->id,
                'column' => 'name',
                'value' => 'Plum',
            ],
        ],
    ])->assertForbidden();

    expect($this->apple->refresh()->only('name', 'price'))->toBe([
        'name' => 'Apple',
        'price' => 10,
    ]);
});

it('answers 403 when the table does not override authorizeEdit', function (): void {
    $this->postJson(cellsUpdateUrl(UnguardedBatchEditProductsTable::class), [
        'changes' => [
            [
                'id' => $this->apple->id,
                'column' => 'name',
                'value' => 'Plum',
            ],
        ],
    ])->assertForbidden();

    expect($this->apple->refresh()->name)->toBe('Apple');
});

it('answers 404 when one of the columns is not editable', function (): void {
    $this->postJson(cellsUpdateUrl(BatchEditProductsTable::class), [
        'changes' => [
            [
                'id' => $this->apple->id,
                'column' => 'name',
                'value' => 'Plum',
            ],
            [
                'id' => $this->apple->id,
                'column' => 'sku',
                'value' => 'B',
            ],
        ],
    ])->assertNotFound();

    expect($this->apple->refresh()->only('name', 'sku'))->toBe([
        'name' => 'Apple',
        'sku' => 'A',
    ]);
});

it('rejects a batch above the configured limit', function (): void {
    config()->set('table-builder.inline_edit.batch_limit', 2);

    $change = [
        'id' => $this->apple->id,
        'column' => 'price',
        'value' => 1,
    ];

    $this->postJson(cellsUpdateUrl(BatchEditProductsTable::class), [
        'changes' => [
            $change,
            $change,
            $change,
        ],
    ])->assertJsonValidationErrors('changes');

    expect($this->apple->refresh()->price)->toBe(10);
});

it('rejects an empty or malformed batch', function (mixed $changes, string $error): void {
    $this->postJson(cellsUpdateUrl(BatchEditProductsTable::class), [
        'changes' => $changes,
    ])->assertJsonValidationErrors($error);
})->with([
    'empty' => [
        [],
        'changes',
    ],
    'a key that is not scalar' => [
        [
            [
                'id' => [
                    1,
                ],
                'column' => 'name',
                'value' => 'Plum',
            ],
        ],
        'changes.0.id',
    ],
    'a missing value' => [
        [
            [
                'id' => 1,
                'column' => 'name',
            ],
        ],
        'changes.0.value',
    ],
]);

it('rejects an unsigned batch', function (): void {
    $this->postJson('/table/update-cells?table='.base64_encode(BatchEditProductsTable::class), [
        'changes' => [
            [
                'id' => $this->apple->id,
                'column' => 'name',
                'value' => 'Plum',
            ],
        ],
    ])->assertForbidden();
});

it('sends the signed batch url and limit with the inline edit payload', function (): void {
    config()->set('table-builder.inline_edit.batch_limit', 50);

    $payload = (new BatchEditProductsTable)->make()->toArray()['inlineEdit'];

    expect($payload['batchUrl'])->toContain('/table/update-cells?')
        ->and($payload['batchUrl'])->toContain('signature=')
        ->and($payload['batchLimit'])->toBe(50);
});

it('refuses to edit cells of a collection table', function (): void {
    TableBuilder::for(collect([
        [
            'id' => 1,
            'name' => 'Apple',
        ],
    ]))
        ->column('name', editable: Editable::text())
        ->updateCells([
            [
                'id' => 1,
                'column' => 'name',
                'value' => 'Pear',
            ],
        ]);
})->throws(LogicException::class);

it('reads the rows of a batch with the same number of queries for any number of cells', function (): void {
    $products = collect(range(1, 10))->map(fn (int $number): Product => Product::query()
        ->create([
            'name' => "Item {$number}",
            'sku' => "S{$number}",
        ]));

    $selectsFor = function (int $count) use ($products): int {
        $changes = $products
            ->take($count)
            ->flatMap(fn (Product $product): array => [
                [
                    'id' => $product->id,
                    'column' => 'name',
                    'value' => "N{$count}",
                ],
                [
                    'id' => $product->id,
                    'column' => 'price',
                    'value' => $count,
                ],
            ])
            ->values()
            ->all();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->postJson(cellsUpdateUrl(BatchEditProductsTable::class), [
            'changes' => $changes,
        ])->assertOk();

        DB::disableQueryLog();

        return collect(DB::getQueryLog())
            ->filter(fn (array $query): bool => str_starts_with(strtolower($query['query']), 'select'))
            ->count();
    };

    expect($selectsFor(1))->toBe($selectsFor(10))
        ->and($products->last()->refresh()->price)->toBe(10);
});

it('finds the rows of a batch by string keys and by numeric keys sent as strings', function (): void {
    $first = Ticket::query()
        ->create([
            'uuid' => '0b9f3c1e-6d1a-4a7e-9a52-1f0c2d3e4f50',
            'title' => 'First',
        ]);

    $second = Ticket::query()
        ->create([
            'uuid' => '7c4e2a10-3b5d-4f6e-8a9b-0c1d2e3f4a5b',
            'title' => 'Second',
        ]);

    $this->postJson(cellsUpdateUrl(UuidBatchEditTicketsTable::class), [
        'changes' => [
            [
                'id' => $second->uuid,
                'column' => 'title',
                'value' => 'Two',
            ],
            [
                'id' => $first->uuid,
                'column' => 'title',
                'value' => 'One',
            ],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('cells.0.value', 'Two')
        ->assertJsonPath('cells.1.value', 'One');

    $this->postJson(cellsUpdateUrl(BatchEditProductsTable::class), [
        'changes' => [
            [
                'id' => (string) $this->apple->id,
                'column' => 'price',
                'value' => 7,
            ],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('cells.0.value', 7);

    expect(Ticket::query()->orderBy('title')->pluck('title')->all())->toBe([
        'One',
        'Two',
    ])
        ->and($this->apple->refresh()->price)->toBe(7);
});
