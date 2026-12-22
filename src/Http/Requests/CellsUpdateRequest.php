<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use TranquilTools\TableBuilder\Http\Requests\Concerns\ValidatesRowKeys;
use TranquilTools\TableBuilder\Support\InlineEditLimits;

class CellsUpdateRequest extends FormRequest
{
    use ValidatesRowKeys;

    public function rules(): array
    {
        return [
            'changes' => [
                'required',
                'array',
                'list',
                'max:'.InlineEditLimits::batch(),
            ],
            'changes.*' => [
                'required',
                'array',
            ],
            'changes.*.id' => [
                'required',
                $this->rowKeyRule(...),
            ],
            'changes.*.column' => [
                'required',
                'string',
            ],
            'changes.*.value' => [
                'present',
            ],
        ];
    }

    /**
     * @return array<int, array{id: int|string, column: string, value: mixed}>
     */
    public function changes(): array
    {
        return array_map(fn (array $change): array => [
            'id' => $this->normalizeRowKey($change['id']),
            'column' => (string) $change['column'],
            'value' => $change['value'] ?? null,
        ], $this->input('changes', []));
    }

    /**
     * @return array<int, string>
     */
    public function columnKeys(): array
    {
        return array_values(array_unique(array_column($this->changes(), 'column')));
    }
}
