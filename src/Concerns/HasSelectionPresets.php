<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use Closure;
use LogicException;

trait HasSelectionPresets
{
    /**
     * @var list<array{key: string, label: string, icon: string|null, matches: Closure}>
     */
    protected array $selectionPresets = [];

    public function selectionPreset(string $label, callable $matches, ?string $icon = null): self
    {
        $this->selectionPresets[] = [
            'key' => (string) count($this->selectionPresets),
            'label' => $label,
            'icon' => $icon,
            'matches' => Closure::fromCallable($matches),
        ];

        return $this;
    }

    /**
     * @return list<array{key: string, label: string, icon: string|null}>
     */
    protected function selectionPresetsPayload(): array
    {
        return array_map(
            fn (array $preset): array => [
                'key' => $preset['key'],
                'label' => $preset['label'],
                'icon' => $preset['icon'],
            ],
            $this->selectionPresets,
        );
    }

    /**
     * @param  array<string, mixed>  $itemArray
     * @return array<string, mixed>
     */
    protected function applySelectionPresets(array $itemArray, mixed $item): array
    {
        if ($this->selectionPresets === []) {
            return $itemArray;
        }

        if (array_key_exists('__selectionPresets', $itemArray)) {
            throw new LogicException('A row already has a "__selectionPresets" value, which selectionPreset() would overwrite. Rename that column or alias it in the query.');
        }

        $matching = collect($this->selectionPresets)
            ->filter(fn (array $preset): bool => (bool) call_user_func($preset['matches'], $item))
            ->pluck('key')
            ->values()
            ->all();

        if ($matching === []) {
            return $itemArray;
        }

        $itemArray['__selectionPresets'] = $matching;

        return $itemArray;
    }
}
