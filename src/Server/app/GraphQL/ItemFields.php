<?php

namespace App\GraphQL;

use App\Models\Item;

/** Hands enum-cast attributes to GraphQL as the values its enums map from. */
final class ItemFields
{
    public function status(Item $item): string
    {
        return $item->status->value;
    }

    public function visibility(Item $item): string
    {
        return $item->visibility->value;
    }
}
