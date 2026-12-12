<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Enums\ItemVisibility;
use App\Exceptions\NotFoundException;
use App\Models\Item;
use App\Search\ItemSearchSync;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class ItemService
{
    public const MAX_COUNT = 500;

    public const DEFAULT_COUNT = 50;

    public function __construct(private readonly ?ItemSearchSync $search = null) {}

    /** Returns one item by id or slug, optionally filtered by status and visibility. */
    public function getItem(?string $id = null, ?string $slug = null, ?ItemStatus $status = null, ?ItemVisibility $visibility = null): Item
    {
        if ($id === null && $slug === null) {
            throw new InvalidArgumentException('Either id or slug must be provided.');
        }

        $item = Item::query()
            ->when($id !== null, fn ($q) => $q->whereKey($id))
            ->when($slug !== null, fn ($q) => $q->where('slug', $slug))
            ->when($status !== null, fn ($q) => $q->where('status', $status->value))
            ->when($visibility !== null, fn ($q) => $q->where('visibility', $visibility->value))
            ->first();

        if ($item === null) {
            $identifier = $id ?? $slug ?? 'unknown';
            Log::warning("Item not found: {$identifier}");
            throw new NotFoundException('Item', $identifier);
        }

        return $item;
    }

    /**
     * Lists items. Published items sort by sort order then publish date, newest first; everything
     * else by last modified, newest first. maxDate pages by last modified.
     *
     * @return Collection<int, Item>
     */
    public function getItems(
        ?ItemStatus $status = null,
        ?ItemVisibility $visibility = null,
        ?string $contentType = null,
        ?DateTimeInterface $maxDate = null,
        ?int $count = null,
        int $skip = 0,
    ): Collection {
        if ($count !== null && $count > self::MAX_COUNT) {
            throw new InvalidArgumentException('Item limit is '.self::MAX_COUNT." (Parameter 'count')");
        }

        $query = Item::query()
            ->when($status !== null, fn ($q) => $q->where('status', $status->value))
            ->when($visibility !== null, fn ($q) => $q->where('visibility', $visibility->value))
            ->when($contentType !== null, fn ($q) => $q->where('content_type', $contentType))
            ->when($maxDate !== null, fn ($q) => $q->where('last_modified_at', '<', $maxDate));

        if ($status === ItemStatus::Published) {
            $query->orderBy('sort_order')->orderByDesc('published_at');
        } else {
            $query->orderByDesc('last_modified_at');
        }

        return $query->skip(max(0, $skip))->take($count ?? self::DEFAULT_COUNT)->get();
    }

    public function addItem(Item $item): Item
    {
        Log::info("Adding new item: {$item->title}");
        $item->save();
        $this->search?->sync($item);

        return $item;
    }

    /** @param array $values Attribute values as Item::applyUpdate takes them. */
    public function updateItem(string $id, array $values, ?string $modifiedBy): Item
    {
        $item = Item::query()->find($id) ?? throw new NotFoundException('Item', $id);
        $item->applyUpdate($values, $modifiedBy)->save();
        $this->search?->sync($item);

        return $item;
    }

    public function deleteItem(string $id): void
    {
        $item = Item::query()->find($id) ?? throw new NotFoundException('Item', $id);
        $item->delete();
        $this->search?->remove($id);
    }
}
