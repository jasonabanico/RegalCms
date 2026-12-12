<?php

namespace App\GraphQL\Queries;

use App\Search\SearchDocument;
use App\Search\SearchIndex;
use App\Search\SearchRequest;
use App\Search\SearchSchemaRegistry;
use App\Search\SearchSort;

/** Searches this host's site. Anonymous callers see public rows only. */
final class SearchQuery
{
    public function __construct(
        private readonly SearchIndex $index,
        private readonly SearchSchemaRegistry $schemas,
    ) {}

    public function __invoke(mixed $root, array $args): array
    {
        $in = $args['input'];
        $siteKey = config('search.site_key');

        $result = $this->index->search(new SearchRequest(
            siteKey: $siteKey,
            text: $in['text'] ?? null,
            contentTypes: $in['contentTypes'] ?? null,
            language: $in['language'] ?? null,
            terms: $in['terms'] ?? [],
            ranges: $in['ranges'] ?? [],
            dateRanges: $in['dateRanges'] ?? [],
            flags: $in['flags'] ?? [],
            near: $in['near'] ?? null,
            sort: SearchSort::from($in['sort'] ?? 'RELEVANCE'),
            orderByNumber: $in['orderByNumber'] ?? null,
            skip: $in['skip'] ?? 0,
            take: $in['take'] ?? 20,
        ));

        return [
            'total' => $result->total,
            'items' => $result->items->map(fn (SearchDocument $d) => $this->hit($siteKey, $d))->all(),
        ];
    }

    private function hit(string $siteKey, SearchDocument $d): array
    {
        $attributes = [];
        foreach ($this->schemas->resolve($siteKey, $d->content_type)?->attributes ?? [] as $a) {
            $value = $d->getAttribute($a->column());
            if ($value !== null) {
                $attributes[$a->name] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i:s.v\Z') : $value;
            }
        }

        return [
            'itemId' => $d->item_id,
            'contentType' => $d->content_type,
            'language' => $d->language,
            'slug' => $d->slug,
            'url' => $d->url,
            'title' => $d->title,
            'summary' => $d->summary,
            'imageUrl' => $d->image_url,
            'latitude' => $d->latitude,
            'longitude' => $d->longitude,
            'publishedAt' => $d->published_at,
            'updatedAt' => $d->updated_at,
            'attributes' => $attributes,
            'extras' => $d->extras,
        ];
    }
}
