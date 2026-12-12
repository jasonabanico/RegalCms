<?php

namespace App\GraphQL\Queries;

use App\Enums\ItemStatus;
use App\Enums\ItemVisibility;
use App\Models\Item;
use App\Services\ItemService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

final class ItemQuery
{
    public function __construct(private readonly ItemService $items) {}

    public function getItem(mixed $root, array $args): Item
    {
        $id = $args['id'] ?? null;
        if ($id !== null && ! Str::isUuid($id)) {
            throw new InvalidArgumentException("'{$id}' is not a valid item id. (Parameter 'id')");
        }

        return $this->items->getItem(
            $id,
            $args['slug'] ?? null,
            isset($args['status']) ? ItemStatus::from($args['status']) : null,
            isset($args['visibility']) ? ItemVisibility::from($args['visibility']) : null,
        );
    }

    public function getItems(mixed $root, array $args): Collection
    {
        $maxDate = null;
        if (! empty($args['isoMaxDate'])) {
            try {
                $maxDate = Carbon::parse($args['isoMaxDate'])->utc();
            } catch (Throwable) {
                $maxDate = null; // as before: an unreadable date is ignored
            }
        }

        return $this->items->getItems(
            isset($args['status']) ? ItemStatus::from($args['status']) : null,
            isset($args['visibility']) ? ItemVisibility::from($args['visibility']) : null,
            $args['contentType'] ?? null,
            $maxDate,
            $args['count'] ?? null,
            $args['skip'] ?? 0,
        );
    }
}
