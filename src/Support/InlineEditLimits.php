<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Support;

final class InlineEditLimits
{
    public const DEFAULT_BATCH_LIMIT = 500;

    public static function batch(): int
    {
        return max(1, (int) config('table-builder.inline_edit.batch_limit', self::DEFAULT_BATCH_LIMIT));
    }
}
