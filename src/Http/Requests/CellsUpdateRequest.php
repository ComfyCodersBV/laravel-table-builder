<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class CellsUpdateRequest extends FormRequest
{
    public const DEFAULT_LIMIT = 500;

    public static function limit(): int
    {
        return max(1, (int) config('table-builder.inline_edit.batch_limit', self::DEFAULT_LIMIT));
    }

    public function rules(): array
    {
        return [
            'changes' => [
                'required',
                'array',
                'list',
                'max:'.self::limit(),
            ],
            'changes.*' => [
                'required',
                'array',
            ],
            'changes.*.id' => [
                'required',
                $this->scalarRule(...),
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

    private function scalarRule(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_int($value) && ! is_string($value)) {
            $fail("The {$attribute} field must be a key.");
        }
    }

    /**
     * @return array<int, array{id: int|string, column: string, value: mixed}>
     */
    public function changes(): array
    {
        return array_map(fn (array $change): array => [
            'id' => is_int($change['id']) ? $change['id'] : (string) $change['id'],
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
