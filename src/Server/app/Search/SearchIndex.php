<?php

namespace App\Search;

interface SearchIndex
{
    /** Replaces the row for the document's site, item and language. */
    public function upsert(SearchDocument $document): void;

    /** Deletes the item's rows, in one language or (null) all of them. */
    public function delete(string $siteKey, string $itemId, ?string $language = null): int;

    public function search(SearchRequest $request): SearchResult;

    /**
     * Regenerates every row of a site from the given documents, in one transaction.
     *
     * @param  iterable<SearchDocument>  $documents
     */
    public function reindexSite(string $siteKey, iterable $documents): int;
}
