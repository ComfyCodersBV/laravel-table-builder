<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use TranquilTools\TableBuilder\Http\Requests\Concerns\ValidatesRowKeys;

class CellUpdateRequest extends FormRequest
{
    use ValidatesRowKeys;

    public function rules(): array
    {
        return [
            'id' => [
                'required',
                $this->rowKeyRule(...),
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

    public function rowId(): int|string
    {
        return $this->normalizeRowKey($this->input('id'));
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
