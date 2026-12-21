<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Search;

use Carbon\CarbonImmutable;
use DateTimeImmutable;

final readonly class DateCondition
{
    private const OPERATOR_PATTERN = '/^(>=|<=|>|<)(.*)$/s';

    public function __construct(
        public ?string $from,
        public ?string $to,
    ) {}

    public static function parse(string $value, string $timezone): ?self
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();

        if (str_contains($value, '..')) {
            return self::range($value, $today);
        }

        if (preg_match(self::OPERATOR_PATTERN, $value, $matches) !== 1) {
            $date = self::date($value, $today);

            return is_null($date) ? null : new self($date->toDateString(), $date->toDateString());
        }

        $date = self::date($matches[2], $today);

        if (is_null($date)) {
            return null;
        }

        return match ($matches[1]) {
            '>' => new self($date->addDay()->toDateString(), null),
            '>=' => new self($date->toDateString(), null),
            '<' => new self(null, $date->subDay()->toDateString()),
            default => new self(null, $date->toDateString()),
        };
    }

    public function toFilterValue(): string
    {
        return sprintf('%s..%s', $this->from ?? '', $this->to ?? '');
    }

    private static function range(string $value, CarbonImmutable $today): ?self
    {
        [$from, $to] = explode('..', $value, 2);

        $fromDate = self::date($from, $today);
        $toDate = self::date($to, $today);

        if ((trim($from) !== '' && is_null($fromDate)) || (trim($to) !== '' && is_null($toDate))) {
            return null;
        }

        if (is_null($fromDate) && is_null($toDate)) {
            return null;
        }

        return new self($fromDate?->toDateString(), $toDate?->toDateString());
    }

    private static function date(string $value, CarbonImmutable $today): ?CarbonImmutable
    {
        $value = strtolower(trim($value));

        if ($value === 'today') {
            return $today;
        }

        if ($value === 'yesterday') {
            return $today->subDay();
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return CarbonImmutable::instance($date);
    }
}
