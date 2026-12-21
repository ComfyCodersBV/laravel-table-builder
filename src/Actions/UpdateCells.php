<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as BaseQueryBuilder;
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
        $prepared = $this->prepare($scope, $keyName, $changes);

        return $this->connection($scope)->transaction(fn (): array => collect($changes)
            ->map(fn (array $change, int $index): mixed => $this->updateCell->apply(
                $scope,
                $change['column'],
                $keyName,
                $change['id'],
                $prepared[$index],
            ))
            ->all());
    }

    /**
     * @param  array<int, array{column: Column, id: int|string, value: mixed}>  $changes
     * @return array<int, array{row: mixed, value: mixed}>
     *
     * @throws ValidationException
     */
    private function prepare(EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope, string $keyName, array $changes): array
    {
        $prepared = [];
        $errors = [];

        foreach ($changes as $index => $change) {
            try {
                $prepared[$index] = $this->updateCell->prepare(
                    $scope,
                    $change['column'],
                    $keyName,
                    $change['id'],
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

    private function connection(EloquentBuilder|BaseQueryBuilder|SpatieQueryBuilder $scope): ConnectionInterface
    {
        if ($scope instanceof SpatieQueryBuilder) {
            return $scope->getEloquentBuilder()->getConnection();
        }

        return $scope->getConnection();
    }
}
