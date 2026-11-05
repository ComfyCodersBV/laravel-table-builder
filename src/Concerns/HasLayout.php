<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use InvalidArgumentException;

trait HasLayout
{
    public const LAYOUTS = [
        'table',
        'grid',
    ];

    protected string $layout = 'table';

    protected bool $layoutToggle = false;

    public function layout(string $layout): self
    {
        if (! in_array($layout, self::LAYOUTS, true)) {
            throw new InvalidArgumentException('The table layout must be one of: '.implode(', ', self::LAYOUTS).'.');
        }

        $this->layout = $layout;

        return $this;
    }

    public function grid(): self
    {
        return $this->layout('grid');
    }

    public function layoutToggle(bool $enabled = true): self
    {
        $this->layoutToggle = $enabled;

        return $this;
    }

    public function getLayout(): string
    {
        return $this->layout;
    }

    public function showsLayoutToggle(): bool
    {
        return $this->layoutToggle;
    }

    public function currentLayout(): string
    {
        if (! $this->layoutToggle) {
            return $this->layout;
        }

        $requested = $this->query('layout');

        return is_string($requested) && in_array($requested, self::LAYOUTS, true) ? $requested : $this->layout;
    }

    /**
     * @return array{layout: string, defaultLayout: string, layoutToggle: bool}
     */
    protected function layoutPayload(): array
    {
        return [
            'layout' => $this->currentLayout(),
            'defaultLayout' => $this->layout,
            'layoutToggle' => $this->layoutToggle,
        ];
    }
}
