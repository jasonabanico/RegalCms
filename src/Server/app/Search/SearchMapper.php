<?php

namespace App\Search;

/**
 * Maps a source object (an Item, or anything else a site indexes) to a search row.
 * Return null for anything that should not be searchable.
 *
 * @template TSource
 */
interface SearchMapper
{
    /** @param TSource $source */
    public function map(mixed $source, SearchSchemaRegistry $schemas): ?SearchDocument;
}
