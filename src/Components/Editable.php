<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Components;

use Closure;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

final class Editable implements Arrayable
{
    public const TEXT = 'text';

    public const SELECT = 'select';

    public const NUMBER = 'number';

    public const CHECKBOX = 'checkbox';

    public const TOGGLE = 'toggle';

    /**
     * @var array<int|string, string>
     */
    private array $options = [];

    private int $decimals = 0;

    private ?float $min = null;

    private ?float $max = null;

    private ?float $step = null;

    private ?string $placeholder = null;

    /**
     * @var array<int, mixed>
     */
    private array $rules = [];

    private ?Closure $can = null;

    private ?Closure $saveUsing = null;

    private function __construct(public readonly string $type) {}

    public static function text(): self
    {
        return new self(self::TEXT);
    }

    /**
     * @param  array<int|string, string>  $options
     */
    public static function select(array $options): self
    {
        if ($options === []) {
            throw new InvalidArgumentException('A select editor needs at least one option.');
        }

        $editable = new self(self::SELECT);
        $editable->options = $options;

        return $editable;
    }

    public static function number(int $decimals = 0, ?float $min = null, ?float $max = null, ?float $step = null): self
    {
        if ($decimals < 0) {
            throw new InvalidArgumentException('A number editor cannot have a negative number of decimals.');
        }

        if (! is_null($min) && ! is_null($max) && $min > $max) {
            throw new InvalidArgumentException('The minimum of a number editor cannot be greater than its maximum.');
        }

        if (! is_null($step) && $step <= 0) {
            throw new InvalidArgumentException('The step of a number editor must be greater than zero.');
        }

        $editable = new self(self::NUMBER);
        $editable->decimals = $decimals;
        $editable->min = $min;
        $editable->max = $max;
        $editable->step = $step;

        return $editable;
    }

    public static function checkbox(): self
    {
        return new self(self::CHECKBOX);
    }

    public static function toggle(): self
    {
        return new self(self::TOGGLE);
    }

    /**
     * @param  array<int, mixed>  $rules
     */
    public function rules(array $rules): self
    {
        $this->rules = $rules;

        return $this;
    }

    public function can(callable $can): self
    {
        $this->can = Closure::fromCallable($can);

        return $this;
    }

    public function saveUsing(callable $saveUsing): self
    {
        $this->saveUsing = Closure::fromCallable($saveUsing);

        return $this;
    }

    public function placeholder(?string $placeholder): self
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function allows(mixed $row): bool
    {
        if (is_null($this->can)) {
            return true;
        }

        return (bool) call_user_func($this->can, $row);
    }

    public function hasSaveCallback(): bool
    {
        return ! is_null($this->saveUsing);
    }

    public function save(mixed $row, mixed $value): void
    {
        if (is_null($this->saveUsing)) {
            return;
        }

        call_user_func($this->saveUsing, $row, $value);
    }

    public function isNullable(): bool
    {
        if ($this->isBoolean()) {
            return false;
        }

        return ! collect($this->rules)
            ->filter(fn (mixed $rule): bool => is_string($rule))
            ->flatMap(fn (string $rule): array => explode('|', $rule))
            ->contains('required');
    }

    public function isBoolean(): bool
    {
        return in_array($this->type, [
            self::CHECKBOX,
            self::TOGGLE,
        ], true);
    }

    /**
     * @return array<int, mixed>
     */
    public function validationRules(): array
    {
        return [
            ...$this->typeRules(),
            ...$this->rules,
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function typeRules(): array
    {
        return match ($this->type) {
            self::SELECT => [
                'nullable',
                Rule::in(array_map('strval', array_keys($this->options))),
            ],
            self::NUMBER => $this->numberRules(),
            self::CHECKBOX, self::TOGGLE => [
                'required',
                'boolean',
            ],
            default => [
                'nullable',
                'string',
            ],
        };
    }

    /**
     * @return array<int, string>
     */
    private function numberRules(): array
    {
        $rules = [
            'nullable',
            'numeric',
            $this->decimals === 0 ? 'integer' : sprintf('decimal:0,%d', $this->decimals),
        ];

        if (! is_null($this->min)) {
            $rules[] = sprintf('min:%s', $this->min);
        }

        if (! is_null($this->max)) {
            $rules[] = sprintf('max:%s', $this->max);
        }

        return $rules;
    }

    public function normalize(mixed $value): mixed
    {
        if (is_null($value) || $value === '') {
            return $this->isBoolean() ? false : null;
        }

        return match ($this->type) {
            self::CHECKBOX, self::TOGGLE => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            self::NUMBER => $this->decimals === 0 ? (int) $value : round((float) $value, $this->decimals),
            self::SELECT => $this->optionKey($value),
            default => $value,
        };
    }

    private function optionKey(mixed $value): int|string
    {
        foreach (array_keys($this->options) as $key) {
            if ((string) $key === (string) $value) {
                return $key;
            }
        }

        return (string) $value;
    }

    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'options' => $this->optionList(),
            'decimals' => $this->decimals,
            'min' => $this->min,
            'max' => $this->max,
            'step' => $this->step,
            'placeholder' => $this->placeholder,
            'nullable' => $this->isNullable(),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function optionList(): array
    {
        $list = [];

        foreach ($this->options as $value => $label) {
            $list[] = [
                'value' => (string) $value,
                'label' => $label,
            ];
        }

        return $list;
    }
}
