<?php

namespace App\Search;

use Illuminate\Support\Collection;

final class SearchResult
{
    /** @param Collection<int, SearchDocument> $items */
    public function __construct(public readonly Collection $items, public readonly int $total) {}
}
