<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Components;

use Closure;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Column implements Arrayable
{
    public const BREAKPOINTS = [
        'sm',
        'md',
        'lg',
        'xl',
    ];

    public function __construct(
        public string $key,
        public string $label,
        public bool $canBeHidden,
        public bool $hidden,
        public bool|Closure $sortable,
        public bool|string $sorted,
        public bool $highlight,
        public array|string|null $classes = null,
        public ?Closure $as = null,
        public string $alignment = 'left',
        public bool $clickable = true,
        public bool $boolean = false,
        public ?Closure $exportAs = null,
        public bool $export = true,
        public array|string|null $headerClasses = null,
        public ?string $hideBelow = null,
        public ?Closure $url = null,
        public ?Editable $editable = null,
    ) {
        $this->classes = self::cssClasses($classes);
        $this->headerClasses = self::cssClasses($headerClasses);
        $this->hideBelow = self::breakpoint($hideBelow);
    }

    public static function breakpoint(?string $breakpoint): ?string
    {
        if (is_null($breakpoint) || in_array($breakpoint, self::BREAKPOINTS, true)) {
            return $breakpoint;
        }

        throw new InvalidArgumentException('The breakpoint must be one of: '.implode(', ', self::BREAKPOINTS).'.');
    }

    private static function cssClasses(array|string|null $classes): string
    {
        if (is_array($classes)) {
            $classes = self::flattenClasses($classes);
        }

        return Arr::toCssClasses($classes);
    }

    private static function flattenClasses(array $classes): array
    {
        $flattened = [];

        foreach ($classes as $key => $value) {
            if (is_array($value)) {
                $flattened = array_merge($flattened, self::flattenClasses($value));

                continue;
            }

            if (is_string($key)) {
                $flattened[$key] = $value;

                continue;
            }

            $flattened[] = $value;
        }

        return $flattened;
    }

    public function clone(): static
    {
        return clone $this;
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'can_be_hidden' => $this->canBeHidden,
            'hidden' => $this->hidden,
            'sortable' => $this->sortable !== false,
            'sorted' => $this->sorted,
            'highlight' => $this->highlight,
            'class' => $this->classes,
            'head_class' => $this->headerClasses,
            'hide_below' => $this->hideBelow,
            'alignment' => $this->alignment,
            'clickable' => $this->clickable,
            'boolean' => $this->boolean,
            'editable' => $this->editable?->toArray(),
        ];
    }

    public function isEditable(): bool
    {
        return ! is_null($this->editable);
    }

    public function hasUrl(): bool
    {
        return ! is_null($this->url);
    }

    public function urlFor(mixed $item): ?string
    {
        if (is_null($this->url)) {
            return null;
        }

        $url = call_user_func($this->url, $item);

        return is_string($url) && $url !== '' ? $url : null;
    }

    public function getDataFromItem($item)
    {
        if ($this->isNested()) {
            $results = data_get($item, $this->relationshipName());

            if ($results instanceof Collection) {
                $key = $this->relationshipColumn();

                return $results->map->{$key}->implode(PHP_EOL);
            }
        }

        return data_get($item, $this->key, function () use ($item) {
            if (! is_object($item)) {
                return null;
            }

            return rescue(fn () => $item->{$this->key}, report: false);
        });
    }

    public function exportValue(mixed $item): mixed
    {
        $value = $this->getDataFromItem($item);

        if (! is_null($this->exportAs)) {
            return call_user_func($this->exportAs, $value, $item);
        }

        if (is_null($this->as)) {
            return $value;
        }

        return self::plain(call_user_func($this->as, $value, $item));
    }

    private static function plain(mixed $value): mixed
    {
        if ($value instanceof HtmlString) {
            return trim(html_entity_decode(strip_tags($value->toHtml()), ENT_QUOTES | ENT_HTML5));
        }

        if (is_array($value) && array_key_exists('label', $value)) {
            return $value['label'];
        }

        return $value;
    }

    public function isNested(): bool
    {
        return Str::contains($this->key, '.');
    }

    public function relationshipName(): string
    {
        return Str::beforeLast($this->key, '.');
    }

    public function relationshipColumn(): string
    {
        return Str::afterLast($this->key, '.');
    }
}
