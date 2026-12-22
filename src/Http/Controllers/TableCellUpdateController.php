<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use TranquilTools\TableBuilder\Http\Requests\CellUpdateRequest;
use TranquilTools\TableBuilder\Routing\TableResolver;

class TableCellUpdateController extends Controller
{
    public function __invoke(CellUpdateRequest $request): RedirectResponse|JsonResponse
    {
        $table = TableResolver::fromRequest($request);

        $column = $request->columnKey();

        if (! $table->authorizeEdit($request, $column)) {
            throw new AuthorizationException;
        }

        if (is_null($table->make()->editableColumn($column))) {
            abort(404);
        }

        $result = $table->performCellUpdate($column, $request->rowId(), $request->cellValue());

        if ($request->expectsJson()) {
            return response()->json([
                'updated' => true,
                ...$result,
            ]);
        }

        return redirect()->back();
    }
}
