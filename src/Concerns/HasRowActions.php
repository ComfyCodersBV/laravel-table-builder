<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use TranquilTools\TableBuilder\Components\RowAction;

trait HasRowActions
{
    public const DEFAULT_ROW_ACTION_ICONS = [
        'edit' => 'pencil',
        'delete' => 'trash-2',
    ];

    /**
     * @var array<string, RowAction>
     */
    protected array $rowActions = [];

    protected ?bool $rowActionsIconOnly = null;

    protected static bool $defaultRowActionsIconOnly = false;

    /**
     * @var array<string, string>
     */
    protected static array $defaultRowActionIcons = [];

    /**
     * @param  list<string>|null  $only
     */
    public function rowAction(
        string $label,
        string|Closure|null $url = null,
        ?string $route = null,
        string $method = 'get',
        string|Closure|null $confirm = null,
        string $variant = 'outline',
        bool|Closure $visible = true,
        bool|string|Closure $disabled = false,
        ?string $key = null,
        bool|string $download = false,
        string|Closure|null $icon = null,
        ?bool $iconOnly = null,
        bool $newTab = false,
        ?bool $replace = null,
        ?bool $preserveState = null,
        ?bool $preserveScroll = null,
        ?array $only = null,
    ): self {
        $key = $key ?: Str::slug($label);

        $this->rowActions[$key] = new RowAction(
            key: $key,
            label: $label,
            url: $url,
            route: $route,
            method: $method,
            confirm: $confirm,
            variant: $variant,
            visible: $visible,
            disabled: $disabled,
            download: $download,
            icon: $icon,
            iconOnly: $iconOnly,
            newTab: $newTab,
            replace: $replace,
            preserveState: $preserveState,
            preserveScroll: $preserveScroll,
            only: $only,
        );

        return $this;
    }

    public function rowActionsIconOnly(bool $iconOnly = true): self
    {
        $this->rowActionsIconOnly = $iconOnly;

        return $this;
    }

    public function rowActionsAreIconOnly(): bool
    {
        return $this->rowActionsIconOnly ?? static::$defaultRowActionsIconOnly;
    }

    public static function defaultRowActionsIconOnly(bool $iconOnly = true): void
    {
        static::$defaultRowActionsIconOnly = $iconOnly;
    }

    /**
     * @param  array<string, string>  $icons
     */
    public static function defaultRowActionIcons(array $icons = self::DEFAULT_ROW_ACTION_ICONS): void
    {
        static::$defaultRowActionIcons = $icons;
    }

    /**
     * @return array<string, string>
     */
    public static function getDefaultRowActionIcons(): array
    {
        return static::$defaultRowActionIcons;
    }

    private function defaultIconFor(RowAction $action): ?string
    {
        $icons = static::$defaultRowActionIcons;

        if (isset($icons[$action->key])) {
            return $icons[$action->key];
        }

        if ($action->method !== 'delete') {
            return null;
        }

        return $icons['delete'] ?? null;
    }

    /**
     * @return array<string, RowAction>
     */
    public function getRowActions(): array
    {
        return $this->rowActions;
    }

    public function hasRowActions(): bool
    {
        return $this->rowActions !== [];
    }

    /**
     * @return array<int, array<int, array<string, mixed>>>
     */
    protected function resolveRowActions(Collection $items): array
    {
        if (! $this->hasRowActions()) {
            return [];
        }

        $iconOnly = $this->rowActionsAreIconOnly();
        $defaultIcons = array_map(fn (RowAction $action): ?string => $this->defaultIconFor($action), $this->rowActions);
        $rowKeyName = $this->rowKeyName();

        return $items
            ->map(fn (mixed $item): array => Collection::make($this->rowActions)
                ->map(fn (RowAction $action, string $key): ?array => $action->resolve($item, $iconOnly, $defaultIcons[$key]))
                ->filter()
                ->map(fn (array $resolved): array => $this->withRowKey($resolved, data_get($item, $rowKeyName)))
                ->values()
                ->all())
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private function withRowKey(array $resolved, mixed $rowKey): array
    {
        if (! is_int($rowKey) && ! is_string($rowKey)) {
            return $resolved;
        }

        return [
            ...$resolved,
            'rowKey' => $rowKey,
        ];
    }
}
