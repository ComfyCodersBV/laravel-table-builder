<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as BaseQueryBuilder;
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
        $row = $this->find($scope, $keyName, $id);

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
        $row = $prepared['row'];

        $this->save($scope, $column, $keyName, $id, $row, $prepared['value']);

        $fresh = $this->find($scope, $keyName, $id);

        if (! is_null($fresh)) {
            return $fresh;
        }

        if (! $row instanceof Model) {
            data_set($row, $column->key, $prepared['value']);
        }

        return $row;
    }

    private function save(
        EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope,
        Column $column,
        string $keyName,
        int|string $id,
        mixed $row,
        mixed $value,
    ): void {
        if ($column->editable->hasSaveCallback()) {
            $column->editable->save($row, $value);

            return;
        }

        if ($row instanceof Model) {
            $row->setAttribute($column->key, $value);
            $row->save();

            return;
        }

        $this->scoped($scope, $keyName, $id)->update([
            $column->key => $value,
        ]);
    }

    private function find(EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope, string $keyName, int|string $id): mixed
    {
        return $this->scoped($scope, $keyName, $id)->first();
    }

    private function scoped(EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope, string $keyName, int|string $id): EloquentBuilder|BaseQueryBuilder
    {
        $query = ($scope instanceof SpatieQueryBuilder ? clone $scope->getEloquentBuilder() : clone $scope)->reorder();

        if ($query instanceof EloquentBuilder) {
            return $query->where($query->qualifyColumn($keyName), $id);
        }

        return $query->where($keyName, $id);
    }
}
