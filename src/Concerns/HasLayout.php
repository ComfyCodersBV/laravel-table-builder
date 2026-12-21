<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use InvalidArgumentException;
use TranquilTools\TableBuilder\Components\Column;

trait HasLayout
{
    public const LAYOUTS = [
        'table',
        'grid',
        'spreadsheet',
    ];

    public const DEFAULT_TOGGLE_LAYOUTS = [
        'table',
        'grid',
    ];

    protected string $layout = 'table';

    protected bool $layoutToggle = false;

    /**
     * @var array<int, string>
     */
    protected array $toggleLayouts = self::DEFAULT_TOGGLE_LAYOUTS;

    protected ?string $gridBelow = null;

    protected bool $stickyFirstColumn = false;

    public function layout(string $layout): self
    {
        $this->layout = self::knownLayout($layout);

        return $this;
    }

    public function grid(): self
    {
        return $this->layout('grid');
    }

    public function spreadsheet(): self
    {
        return $this->layout('spreadsheet');
    }

    /**
     * @param  bool|array<int, string>  $enabled
     */
    public function layoutToggle(bool|array $enabled = true): self
    {
        if (is_bool($enabled)) {
            $this->layoutToggle = $enabled;
            $this->toggleLayouts = self::DEFAULT_TOGGLE_LAYOUTS;

            return $this;
        }

        $layouts = array_values(array_unique(array_map(self::knownLayout(...), $enabled)));

        if (count($layouts) < 2) {
            throw new InvalidArgumentException('The layout toggle needs at least two layouts.');
        }

        $this->layoutToggle = true;
        $this->toggleLayouts = $layouts;

        return $this;
    }

    public function stickyFirstColumn(bool $enabled = true): self
    {
        $this->stickyFirstColumn = $enabled;

        return $this;
    }

    public function gridBelow(?string $breakpoint): self
    {
        $this->gridBelow = Column::breakpoint($breakpoint);

        return $this;
    }

    public function getGridBelow(): ?string
    {
        return $this->gridBelow;
    }

    public function getLayout(): string
    {
        return $this->layout;
    }

    public function showsLayoutToggle(): bool
    {
        return $this->layoutToggle;
    }

    /**
     * @return array<int, string>
     */
    public function getToggleLayouts(): array
    {
        if (in_array($this->layout, $this->toggleLayouts, true)) {
            return $this->toggleLayouts;
        }

        return [
            $this->layout,
            ...$this->toggleLayouts,
        ];
    }

    public function currentLayout(): string
    {
        if (! $this->layoutToggle) {
            return $this->layout;
        }

        $requested = $this->query('layout');

        return is_string($requested) && in_array($requested, $this->getToggleLayouts(), true) ? $requested : $this->layout;
    }

    /**
     * @return array{layout: string, defaultLayout: string, layoutToggle: bool, layouts: array<int, string>, gridBelow: string|null, stickyFirstColumn: bool}
     */
    protected function layoutPayload(): array
    {
        return [
            'layout' => $this->currentLayout(),
            'defaultLayout' => $this->layout,
            'layoutToggle' => $this->layoutToggle,
            'layouts' => $this->layoutToggle ? $this->getToggleLayouts() : [],
            'gridBelow' => $this->gridBelow,
            'stickyFirstColumn' => $this->stickyFirstColumn,
        ];
    }

    private static function knownLayout(string $layout): string
    {
        if (! in_array($layout, self::LAYOUTS, true)) {
            throw new InvalidArgumentException('The table layout must be one of: '.implode(', ', self::LAYOUTS).'.');
        }

        return $layout;
    }
}
