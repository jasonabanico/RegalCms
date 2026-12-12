<?php

namespace App\Search;

use Illuminate\Support\Facades\DB;
use LogicException;

final class MySqlSearchIndex implements SearchIndex
{
    private const BATCH_SIZE = 200;

    public function __construct(private readonly SearchSchemaRegistry $schemas, private readonly int $maxTake = 100) {}

    public function upsert(SearchDocument $document): void
    {
        DB::transaction(function () use ($document) {
            $this->delete($document->site_key, $document->item_id, $document->language);
            $document->exists = false;
            $document->save();
        });
    }

    public function delete(string $siteKey, string $itemId, ?string $language = null): int
    {
        return SearchDocument::query()
            ->where('site_key', $siteKey)
            ->where('item_id', $itemId)
            ->when($language !== null, fn ($q) => $q->where('language', $language))
            ->delete();
    }

    public function search(SearchRequest $request): SearchResult
    {
        $sql = SearchSqlBuilder::build($request, $this->schemas, $this->maxTake);

        $total = (int) DB::selectOne($sql->count, $sql->countBindings)->total;
        if ($total === 0) {
            return new SearchResult(collect(), 0);
        }

        $rows = DB::select($sql->select, $sql->selectBindings);

        return new SearchResult(SearchDocument::hydrate(array_map(fn ($r) => (array) $r, $rows)), $total);
    }

    public function reindexSite(string $siteKey, iterable $documents): int
    {
        return DB::transaction(function () use ($siteKey, $documents) {
            SearchDocument::query()->where('site_key', $siteKey)->delete();

            $written = 0;
            foreach ($documents as $doc) {
                if ($doc->site_key !== $siteKey) {
                    throw new LogicException("Document {$doc->item_id} belongs to site '{$doc->site_key}', not '{$siteKey}'.");
                }
                $doc->exists = false;
                $doc->save();
                $written++;
            }

            return $written;
        });
    }
}
