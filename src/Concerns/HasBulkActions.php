<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use TranquilTools\TableBuilder\Components\BulkAction;

trait HasBulkActions
{
    /**
     * @var array<int, BulkAction>
     */
    protected array $bulkActions = [];

    protected bool $bulkActionsAlwaysVisible = false;

    /**
     * @var array{singular: string, plural: string}|null
     */
    protected ?array $selectionNoun = null;

    public function getBulkActions(): array
    {
        return $this->bulkActions;
    }

    public function hasBulkActions(): bool
    {
        return ! empty($this->bulkActions);
    }

    public function bulkActionsAlwaysVisible(bool $enabled = true): self
    {
        $this->bulkActionsAlwaysVisible = $enabled;

        return $this;
    }

    public function selectionNoun(string $singular, string $plural): self
    {
        $this->selectionNoun = [
            'singular' => $singular,
            'plural' => $plural,
        ];

        return $this;
    }

    /**
     * @param  array<string|int, string>  $choices
     */
    public function bulkAction(
        string $label,
        ?callable $each = null,
        ?callable $before = null,
        ?callable $after = null,
        bool|string $confirm = '',
        string $confirmText = '',
        string $confirmButton = '',
        string $cancelButton = '',
        bool|string $requirePassword = false,
        array $choices = [],
        string $choicesLabel = '',
        bool $button = false,
        ?string $icon = null,
    ): self {
        $key = count($this->bulkActions);

        $this->bulkActions[$key] = new BulkAction(
            key: (string) $key,
            label: $label,
            tableClass: get_class($this->configurator),
            eachCallback: $each,
            beforeCallback: $before,
            afterCallback: $after,
            confirm: $confirm,
            confirmText: $confirmText,
            confirmButton: $confirmButton,
            cancelButton: $cancelButton,
            requirePassword: $requirePassword,
            tableParameters: $this->configurator->signedParameters(),
            choices: $choices,
            choicesLabel: $choicesLabel,
            button: $button,
            icon: $icon,
        );

        return $this;
    }
}
