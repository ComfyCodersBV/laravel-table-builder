<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as BaseQueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Spatie\QueryBuilder\QueryBuilder as SpatieQueryBuilder;
use TranquilTools\TableBuilder\Components\Column;

class UpdateCell
{
    public function __invoke(
        EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope,
        Column $column,
        string $keyName,
        int|string $id,
        mixed $value,
    ): mixed {
        $prepared = $this->prepare($scope, $column, $keyName, $id, $value);

        return $this->apply($scope, $column, $keyName, $id, $prepared);
    }

    /**
     * @return array{row: mixed, value: mixed}
     */
    public function prepare(
        EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope,
        Column $column,
        string $keyName,
        int|string $id,
        mixed $value,
    ): array {
        return $this->prepareRow($column, $this->find($scope, $keyName, $id), $value);
    }

    /**
     * @return array{row: mixed, value: mixed}
     */
    public function prepareRow(Column $column, mixed $row, mixed $value): array
    {
        if (is_null($row)) {
            abort(404);
        }

        $editable = $column->editable;

        if (! $editable->allows($row)) {
            throw new AuthorizationException;
        }

        Validator::make(
            [
                'value' => $value,
            ],
            [
                'value' => $editable->validationRules(),
            ],
            [],
            [
                'value' => $column->label,
            ],
        )->validate();

        return [
            'row' => $row,
            'value' => $editable->normalize($value),
        ];
    }

    /**
     * @param  array{row: mixed, value: mixed}  $prepared
     */
    public function apply(
        EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope,
        Column $column,
        string $keyName,
        int|string $id,
        array $prepared,
    ): mixed {
        $this->store($scope, $column, $keyName, $id, $prepared);

        return $this->find($scope, $keyName, $id) ?? $this->storedRow($column, $prepared);
    }

    /**
     * @param  array{row: mixed, value: mixed}  $prepared
     */
    public function store(
        EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope,
        Column $column,
        string $keyName,
        int|string $id,
        array $prepared,
    ): void {
        if ($column->editable->hasSaveCallback()) {
            $column->editable->save($prepared['row'], $prepared['value']);

            return;
        }

        if ($prepared['row'] instanceof Model) {
            $prepared['row']->setAttribute($column->key, $prepared['value']);
            $prepared['row']->save();

            return;
        }

        $this->scoped($scope, $keyName, $id)->update([
            $column->key => $prepared['value'],
        ]);
    }

    /**
     * @param  array{row: mixed, value: mixed}  $prepared
     */
    public function storedRow(Column $column, array $prepared): mixed
    {
        $row = $prepared['row'];

        if (! $row instanceof Model) {
            data_set($row, $column->key, $prepared['value']);
        }

        return $row;
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return Collection<array-key, mixed>
     */
    public function findMany(
        EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope,
        string $keyName,
        array $ids,
    ): Collection {
        $query = $this->unordered($scope);

        $column = $query instanceof EloquentBuilder ? $query->qualifyColumn($keyName) : $keyName;

        return collect($query->whereIn($column, array_values(array_unique($ids)))->get())
            ->keyBy(fn (mixed $row): string => (string) data_get($row, $keyName));
    }

    public function find(
        EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope,
        string $keyName,
        int|string $id,
    ): mixed {
        return $this->scoped($scope, $keyName, $id)->first();
    }

    private function scoped(EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope, string $keyName, int|string $id): EloquentBuilder|BaseQueryBuilder
    {
        $query = $this->unordered($scope);

        if ($query instanceof EloquentBuilder) {
            return $query->where($query->qualifyColumn($keyName), $id);
        }

        return $query->where($keyName, $id);
    }

    private function unordered(EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope): EloquentBuilder|BaseQueryBuilder
    {
        return ($scope instanceof SpatieQueryBuilder ? clone $scope->getEloquentBuilder() : clone $scope)->reorder();
    }
}
