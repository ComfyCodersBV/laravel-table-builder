<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Http\Requests\Concerns;

use Closure;

trait ValidatesRowKeys
{
    private function rowKeyRule(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_int($value) && ! is_string($value)) {
            $fail("The {$attribute} field must be a key.");
        }
    }

    private function normalizeRowKey(mixed $value): int|string
    {
        return is_int($value) ? $value : (string) $value;
    }
}
