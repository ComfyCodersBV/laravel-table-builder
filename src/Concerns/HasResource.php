<?php

declare(strict_types=1);

namespace TranquilTools\TableBuilder\Concerns;

use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use TranquilTools\TableBuilder\Components\RowAction;

trait HasResource
{
    public $rowLinkCallable;

    public string $rowLinkType = '';

    public string $rowLinkTarget = '_self';

    public string $rowLinkMethod = 'get';

    protected string $primaryKey = '';

    public function rowLink(
        callable $callback,
        bool $modal = false,
        bool $href = false,
        bool $newTab = false,
        string $method = 'get',
    ): self {
        $method = strtolower($method);

        if (! in_array($method, RowAction::METHODS, true)) {
            throw new InvalidArgumentException('Row link method must be one of: '.implode(', ', RowAction::METHODS).'.');
        }

        if ($method !== 'get' && ($modal || $href || $newTab)) {
            throw new InvalidArgumentException('A row link can only be a modal, a plain href or open in a new tab with the get method.');
        }

        $this->rowLinkCallable = $callback;
        $this->rowLinkMethod = $method;

        $this->rowLinkType = $modal ? 'modal' : ($href ? 'href' : 'link');
        $this->rowLinkTarget = $newTab ? '_blank' : '_self';

        return $this;
    }

    protected function resolveRowLinks(): self
    {
        if (! $this->rowLinkCallable) {
            return $this;
        }

        $this->loadResource();

        $collection = $this->resource instanceof LengthAwarePaginator
            ? $this->resource->items()
            : $this->resource;

        $this->rowLinks = Collection::make($collection)->map($this->rowLinkCallable);

        return $this;
    }

    public function rowModal(callable $callback): self
    {
        return $this->rowLink($callback, modal: true);
    }

    public function perPage(): int
    {
        $this->loadResource();

        if ($this->resource instanceof LengthAwarePaginator) {
            return $this->resource->perPage();
        }

        return count($this->resource);
    }

    public function totalOnThisPage()
    {
        $this->loadResource();

        if ($this->resource instanceof LengthAwarePaginator) {
            return count($this->resource->items());
        }

        return count($this->resource);
    }

    public function totalOnAllPages()
    {
        $this->loadResource();

        if ($this->resource instanceof LengthAwarePaginator) {
            return $this->resource->total();
        }

        return count($this->resource);
    }

    public function isEmpty(): bool
    {
        $this->loadResource();

        return count($this->resource) === 0;
    }

    public function isNotEmpty(): bool
    {
        return ! $this->isEmpty();
    }

    public function primaryKey(string $key): self
    {
        $this->primaryKey = $key;

        return $this;
    }

    public function rowKey(string $key): self
    {
        return $this->primaryKey($key);
    }

    public function rowKeyName(): string
    {
        if ($this->primaryKey) {
            return $this->primaryKey;
        }

        $items = is_object($this->resource) && method_exists($this->resource, 'items')
            ? $this->resource->items()
            : $this->resource;

        $first = Collection::make($items)->first();

        return $first instanceof Model ? $first->getKeyName() : 'id';
    }

    public function findPrimaryKey($item)
    {
        if ($this->primaryKey) {
            return data_get($item, $this->primaryKey);
        }

        if ($item instanceof Model) {
            return $item->getKey();
        }

        throw new Exception('No primary key configured');
    }

    public function getPrimaryKeys(): array
    {
        $this->loadResource();

        $ids = [];

        foreach ($this->resource as $item) {
            $ids[] = $this->findPrimaryKey($item);
        }

        return $ids;
    }
}
