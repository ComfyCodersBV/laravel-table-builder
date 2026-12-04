<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Components;

use Closure;
use InvalidArgumentException;

class RowAction
{
    public const METHODS = [
        'get',
        'post',
        'put',
        'patch',
        'delete',
    ];

    public string $method;

    /**
     * @param  list<string>|null  $only
     */
    public function __construct(
        public string $key,
        public string $label,
        public string|Closure|null $url = null,
        public ?string $route = null,
        string $method = 'get',
        public string|Closure|null $confirm = null,
        public string $variant = 'outline',
        public bool|Closure $visible = true,
        public bool|string|Closure $disabled = false,
        public bool|string $download = false,
        public string|Closure|null $icon = null,
        public ?bool $iconOnly = null,
        public bool $newTab = false,
        public ?bool $replace = null,
        public ?bool $preserveState = null,
        public ?bool $preserveScroll = null,
        public ?array $only = null,
    ) {
        $this->method = strtolower($method);

        if (! in_array($this->method, self::METHODS, true)) {
            throw new InvalidArgumentException('Row action method must be one of: '.implode(', ', self::METHODS).'.');
        }

        if ($download !== false && $this->method !== 'get') {
            throw new InvalidArgumentException("Row action [{$label}] can only download with the get method.");
        }

        if ($newTab && $this->method !== 'get') {
            throw new InvalidArgumentException("Row action [{$label}] can only open in a new tab with the get method.");
        }

        if ($newTab && $download !== false && $download !== '') {
            throw new InvalidArgumentException("Row action [{$label}] cannot both download and open in a new tab.");
        }

        if ($this->visitOptions() !== [] && ($newTab || ($download !== false && $download !== ''))) {
            throw new InvalidArgumentException("Row action [{$label}] cannot take visit options when it downloads or opens in a new tab.");
        }

        if (is_null($url) && is_null($route)) {
            throw new InvalidArgumentException("Row action [{$label}] needs a url or a route.");
        }
    }

    /**
     * @return array{key: string, label: string, url: string, method: string, confirm: string|null, variant: string, disabled: bool, disabledReason: string|null, download?: bool|string, newTab?: true, visit?: array{replace?: bool, preserveState?: bool, preserveScroll?: bool, only?: list<string>}, icon?: string, iconOnly?: true}|null
     */
    public function resolve(mixed $item, bool $iconOnlyByDefault = false, ?string $defaultIcon = null): ?array
    {
        if (! $this->isVisibleFor($item)) {
            return null;
        }

        $url = $this->urlFor($item);

        if (is_null($url) || $url === '') {
            return null;
        }

        $disabled = $this->disabled instanceof Closure
            ? call_user_func($this->disabled, $item)
            : $this->disabled;

        $resolved = [
            'key' => $this->key,
            'label' => $this->label,
            'url' => $url,
            'method' => $this->method,
            'confirm' => $this->confirmFor($item),
            'variant' => $this->variant,
            'disabled' => is_string($disabled) ? $disabled !== '' : (bool) $disabled,
            'disabledReason' => is_string($disabled) && $disabled !== '' ? $disabled : null,
        ];

        $icon = $this->iconFor($item) ?? $defaultIcon;

        if (! is_null($icon)) {
            $resolved['icon'] = $icon;
        }

        if (! is_null($icon) && ($this->iconOnly ?? $iconOnlyByDefault)) {
            $resolved['iconOnly'] = true;
        }

        if ($this->newTab) {
            $resolved['newTab'] = true;
        }

        $visit = $this->visitOptions();

        if ($visit !== []) {
            $resolved['visit'] = $visit;
        }

        if ($this->download === false || $this->download === '') {
            return $resolved;
        }

        return [
            ...$resolved,
            'download' => $this->download,
        ];
    }

    /**
     * @return array{replace?: bool, preserveState?: bool, preserveScroll?: bool, only?: list<string>}
     */
    private function visitOptions(): array
    {
        $visit = array_filter([
            'replace' => $this->replace,
            'preserveState' => $this->preserveState,
            'preserveScroll' => $this->preserveScroll,
        ], fn (?bool $option): bool => ! is_null($option));

        if (! is_null($this->only) && $this->only !== []) {
            $visit['only'] = $this->only;
        }

        return $visit;
    }

    private function iconFor(mixed $item): ?string
    {
        $icon = $this->icon instanceof Closure
            ? call_user_func($this->icon, $item)
            : $this->icon;

        return is_string($icon) && $icon !== '' ? $icon : null;
    }

    private function isVisibleFor(mixed $item): bool
    {
        if ($this->visible instanceof Closure) {
            return (bool) call_user_func($this->visible, $item);
        }

        return $this->visible;
    }

    private function confirmFor(mixed $item): ?string
    {
        if (! $this->confirm instanceof Closure) {
            return $this->confirm;
        }

        $confirm = call_user_func($this->confirm, $item);

        return is_string($confirm) && $confirm !== '' ? $confirm : null;
    }

    private function urlFor(mixed $item): ?string
    {
        if ($this->url instanceof Closure) {
            return call_user_func($this->url, $item);
        }

        if (is_string($this->url)) {
            return $this->url;
        }

        return route($this->route, $item);
    }
}
