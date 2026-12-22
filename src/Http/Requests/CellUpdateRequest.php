<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class CellUpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                $this->scalarRule(...),
            ],
            'column' => [
                'required',
                'string',
            ],
            'value' => [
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

    public function rowId(): int|string
    {
        $value = $this->input('id');

        return is_int($value) ? $value : (string) $value;
    }

    public function columnKey(): string
    {
        return (string) $this->input('column');
    }

    public function cellValue(): mixed
    {
        return $this->input('value');
    }
}
