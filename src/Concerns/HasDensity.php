<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use InvalidArgumentException;

trait HasDensity
{
    public const DENSITIES = [
        'normal',
        'compact',
    ];

    protected ?string $density = null;

    protected static string $defaultDensity = 'normal';

    public static function defaultDensity(string $density): void
    {
        static::$defaultDensity = self::validDensity($density);
    }

    public function density(string $density): self
    {
        $this->density = self::validDensity($density);

        return $this;
    }

    public function getDensity(): string
    {
        return $this->density ?? static::$defaultDensity;
    }

    private static function validDensity(string $density): string
    {
        if (! in_array($density, self::DENSITIES, true)) {
            throw new InvalidArgumentException("Unknown table density [{$density}].");
        }

        return $density;
    }
}
