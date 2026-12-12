<?php

namespace App\Search;

use App\Models\Item;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Writes Items to the search index. A failure here is logged and does not fail the content change. */
class ItemSearchSync
{
    public function __construct(
        private readonly SearchIndex $index,
        private readonly ItemSearchMapper $mapper,
        private readonly SearchSchemaRegistry $schemas,
        private readonly string $siteKey,
    ) {}

    public function sync(Item $item): void
    {
        try {
            $this->index->delete($this->siteKey, $item->id);
            $document = $this->mapper->map($item, $this->schemas);
            if ($document !== null) {
                $this->index->upsert($document);
            }
        } catch (Throwable $e) {
            Log::warning("Search index sync failed for item {$item->id}", ['exception' => $e]);
        }
    }

    public function remove(string $itemId): void
    {
        try {
            $this->index->delete($this->siteKey, $itemId);
        } catch (Throwable $e) {
            Log::warning("Search index removal failed for item {$itemId}", ['exception' => $e]);
        }
    }

    /** Rebuilds the site's rows from every Item. */
    public function reindexAll(): int
    {
        $documents = (function () {
            foreach (Item::query()->orderBy('id')->lazy(200) as $item) {
                $doc = $this->mapper->map($item, $this->schemas);
                if ($doc !== null) {
                    yield $doc;
                }
            }
        })();

        return $this->index->reindexSite($this->siteKey, $documents);
    }
}
