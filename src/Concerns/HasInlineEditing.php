<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use Illuminate\Support\Collection;
use LogicException;
use TranquilTools\TableBuilder\Components\Column;
use TranquilTools\TableBuilder\Http\Requests\CellsUpdateRequest;
use TranquilTools\TableBuilder\Routing\SignedTableUrl;

trait HasInlineEditing
{
    private ?Collection $authorizedEditableColumns = null;

    public function editableColumn(string $key): ?Column
    {
        return $this->columns->first(fn (Column $column): bool => $column->key === $key && $column->isEditable());
    }

    public function hasEditableColumns(): bool
    {
        return $this->columns->contains(fn (Column $column): bool => $column->isEditable());
    }

    /**
     * @return array{value: mixed, display: mixed, editable: bool}
     */
    public function updateCell(int|string $id, string $column, mixed $value): array
    {
        throw new LogicException('Cells can only be edited on a table that is built from a query.');
    }

    protected function supportsInlineEditing(): bool
    {
        return false;
    }

    /**
     * @param  array<int, array{id: int|string, column: string, value: mixed}>  $changes
     * @return array<int, array{id: int|string, column: string, value: mixed, display: mixed, editable: bool}>
     */
    public function updateCells(array $changes): array
    {
        throw new LogicException('Cells can only be edited on a table that is built from a query.');
    }

    /**
     * @return array{url: string, batchUrl: string|null, batchLimit: int}|null
     */
    protected function inlineEditPayload(): ?array
    {
        if ($this->authorizedEditableColumns()->isEmpty()) {
            return null;
        }

        $parameters = $this->configurator->signedParameters();

        return [
            'url' => SignedTableUrl::make('table.update-cell', $this->configurator::class, $parameters),
            'batchUrl' => app('router')->has('table.update-cells')
                ? SignedTableUrl::make('table.update-cells', $this->configurator::class, $parameters)
                : null,
            'batchLimit' => CellsUpdateRequest::limit(),
        ];
    }

    /**
     * @param  array<string, mixed>  $itemArray
     * @return array<string, mixed>
     */
    protected function applyEditableCells(array $itemArray, mixed $item, bool $hasRowKey): array
    {
        $columns = $this->authorizedEditableColumns();

        if ($columns->isEmpty() || ! $hasRowKey) {
            return $itemArray;
        }

        if (array_key_exists('__editable', $itemArray)) {
            throw new LogicException('A row already has a "__editable" value, which an editable column would overwrite. Rename that column or alias it in the query.');
        }

        $editable = $columns
            ->filter(fn (Column $column): bool => $column->editable->allows($item))
            ->mapWithKeys(fn (Column $column): array => [
                $column->key => $column->getDataFromItem($item),
            ])
            ->all();

        if ($editable === []) {
            return $itemArray;
        }

        $itemArray['__editable'] = $editable;

        return $itemArray;
    }

    /**
     * @return Collection<int, Column>
     */
    private function authorizedEditableColumns(): Collection
    {
        if (! is_null($this->authorizedEditableColumns)) {
            return $this->authorizedEditableColumns;
        }

        if (! $this->supportsInlineEditing() || is_null($this->configurator) || ! app('router')->has('table.update-cell')) {
            return $this->authorizedEditableColumns = new Collection;
        }

        return $this->authorizedEditableColumns = $this->columns
            ->filter(fn (Column $column): bool => $column->isEditable())
            ->filter(fn (Column $column): bool => $this->configurator->authorizeEdit($this->request, $column->key))
            ->values();
    }
}
