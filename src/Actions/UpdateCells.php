<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as BaseQueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Spatie\QueryBuilder\QueryBuilder as SpatieQueryBuilder;
use Symfony\Component\HttpKernel\Exception\HttpException;
use TranquilTools\TableBuilder\Components\Column;
use TranquilTools\TableBuilder\Support\TableTranslations;

class UpdateCells
{
    public function __construct(
        private readonly UpdateCell $updateCell,
    ) {}

    /**
     * @param  array<int, array{column: Column, id: int|string, value: mixed}>  $changes
     * @return array<int, mixed>
     *
     * @throws ValidationException
     */
    public function __invoke(
        EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope,
        string $keyName,
        array $changes,
    ): array {
        $ids = array_column($changes, 'id');

        $rows = $this->updateCell->findMany($scope, $keyName, $ids);

        $prepared = $this->prepare($scope, $keyName, $rows, $changes);

        return $this->connection($scope)->transaction(function () use ($scope, $keyName, $changes, $prepared, $ids): array {
            foreach ($changes as $index => $change) {
                $this->updateCell->store($scope, $change['column'], $keyName, $change['id'], $prepared[$index]);
            }

            $fresh = $this->updateCell->findMany($scope, $keyName, $ids);

            return collect($changes)
                ->map(fn (array $change, int $index): mixed => $this->row($scope, $keyName, $fresh, $change['id'])
                    ?? $this->updateCell->storedRow($change['column'], $prepared[$index]))
                ->all();
        });
    }

    /**
     * @param  Collection<array-key, mixed>  $rows
     * @param  array<int, array{column: Column, id: int|string, value: mixed}>  $changes
     * @return array<int, array{row: mixed, value: mixed}>
     *
     * @throws ValidationException
     */
    private function prepare(
        EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope,
        string $keyName,
        Collection $rows,
        array $changes,
    ): array {
        $prepared = [];
        $errors = [];

        foreach ($changes as $index => $change) {
            try {
                $prepared[$index] = $this->updateCell->prepareRow(
                    $change['column'],
                    $this->row($scope, $keyName, $rows, $change['id']),
                    $change['value'],
                );
            } catch (ValidationException $exception) {
                $errors["changes.{$index}.value"] = $exception->validator->errors()->get('value');
            } catch (AuthorizationException) {
                $errors["changes.{$index}.value"] = [
                    TableTranslations::get('inline_edit.forbidden'),
                ];
            } catch (HttpException $exception) {
                if ($exception->getStatusCode() !== 404) {
                    throw $exception;
                }

                $errors["changes.{$index}.value"] = [
                    TableTranslations::get('inline_edit.not_found'),
                ];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $prepared;
    }

    /**
     * @param  Collection<array-key, mixed>  $rows
     */
    private function row(
        EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope,
        string $keyName,
        Collection $rows,
        int|string $id,
    ): mixed {
        return $rows->get((string) $id) ?? $this->updateCell->find($scope, $keyName, $id);
    }

    private function connection(EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope): ConnectionInterface
    {
        if ($scope instanceof SpatieQueryBuilder) {
            return $scope->getEloquentBuilder()->getConnection();
        }

        return $scope->getConnection();
    }
}
