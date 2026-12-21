<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use TranquilTools\TableBuilder\Http\Requests\CellsUpdateRequest;
use TranquilTools\TableBuilder\Routing\TableResolver;

class TableCellsUpdateController extends Controller
{
    public function __invoke(CellsUpdateRequest $request): RedirectResponse|JsonResponse
    {
        $table = TableResolver::fromRequest($request);

        $builder = $table->make();

        foreach ($request->columnKeys() as $column) {
            if (! $table->authorizeEdit($request, $column)) {
                throw new AuthorizationException;
            }

            if (is_null($builder->editableColumn($column))) {
                abort(404);
            }
        }

        $cells = $table->performCellUpdates($request->changes());

        if ($request->expectsJson()) {
            return response()->json([
                'updated' => true,
                'cells' => $cells,
            ]);
        }

        return redirect()->back();
    }
}
