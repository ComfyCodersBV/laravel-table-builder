<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Search;

use TranquilTools\TableBuilder\Components\Filter;

final readonly class NumberCondition
{
    private const OPERATOR_PATTERN = '/^(>=|<=|>|<|=)(.*)$/s';

    public function __construct(
        public int|float|null $from,
        public int|float|null $to,
        public bool $fromInclusive = true,
        public bool $toInclusive = true,
    ) {}

    public static function parse(string $value): ?self
    {
        if (str_contains($value, '..')) {
            return self::range($value);
        }

        if (preg_match(self::OPERATOR_PATTERN, $value, $matches) !== 1) {
            return self::exact($value);
        }

        $number = Filter::validNumber($matches[2]);

        if (is_null($number)) {
            return null;
        }

        return match ($matches[1]) {
            '>' => new self($number, null, fromInclusive: false),
            '>=' => new self($number, null),
            '<' => new self(null, $number, toInclusive: false),
            '<=' => new self(null, $number),
            default => new self($number, $number),
        };
    }

    private static function exact(string $value): ?self
    {
        $number = Filter::validNumber($value);

        return is_null($number) ? null : new self($number, $number);
    }

    private static function range(string $value): ?self
    {
        [$from, $to] = explode('..', $value, 2);

        $fromNumber = Filter::validNumber($from);
        $toNumber = Filter::validNumber($to);

        if ((trim($from) !== '' && is_null($fromNumber)) || (trim($to) !== '' && is_null($toNumber))) {
            return null;
        }

        if (is_null($fromNumber) && is_null($toNumber)) {
            return null;
        }

        return new self($fromNumber, $toNumber);
    }
}
