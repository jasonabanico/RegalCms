<?php

namespace App\Search;

use App\Enums\ItemStatus;
use App\Enums\ItemVisibility;
use App\Models\Item;

/**
 * The default Item to search row mapping. Only published, public Items are indexed.
 * The URL is "/{contentType}/{slug}"; a site that routes differently binds its own mapper.
 * The site's schema needs a "tag" term attribute (or an any-type schema that declares it) for tags
 * to be searchable.
 *
 * @implements SearchMapper<Item>
 */
class ItemSearchMapper implements SearchMapper
{
    public function __construct(private readonly string $siteKey) {}

    public function map(mixed $item, SearchSchemaRegistry $schemas): ?SearchDocument
    {
        /** @var Item $item */
        if ($item->status !== ItemStatus::Published || $item->visibility !== ItemVisibility::Public) {
            return null;
        }

        $schema = $schemas->resolve($this->siteKey, $item->content_type);
        if ($schema === null) {
            return null; // the site has not declared this content type, so it is not searchable
        }

        $slug = $item->slug ?? str_replace('-', '', $item->id);
        $builder = (new SearchDocumentBuilder($schemas, $this->siteKey, $item->content_type, $item->id, $item->language))
            ->display($slug, "/{$item->content_type}/{$slug}", $item->title, $item->summary, self::imageOf($item))
            ->text(self::plainText($item))
            ->dates($item->published_at ?? $item->created_at, $item->last_modified_at);

        $tag = $schema->find('tag');
        if ($tag !== null && $tag->kind === SlotKind::Term && $item->tags !== []) {
            $builder->term('tag', ...$item->tags);
        }

        return $builder->build();
    }

    public static function plainText(Item $item): string
    {
        $parts = array_filter([$item->summary, $item->content, implode(' ', $item->tags)], fn ($p) => ! blank($p));
        $text = preg_replace('/<[^>]+>/', ' ', implode(' ', $parts)) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private static function imageOf(Item $item): ?string
    {
        $og = $item->metadata['og']['image'] ?? null;
        if (is_string($og) && $og !== '') {
            return $og;
        }
        $hero = $item->metadata['hero_image_url'] ?? null;

        return is_string($hero) ? $hero : null;
    }
}
