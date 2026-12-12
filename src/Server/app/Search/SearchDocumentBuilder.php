<?php

namespace App\Search;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use LogicException;

/** Writes a search row through the schema; an undeclared name or a value of the wrong kind throws. */
final class SearchDocumentBuilder
{
    /** Longest term value. Term slots carry a multi-valued index of CHAR(191). */
    public const MAX_TERM_LENGTH = 191;

    private readonly SearchTypeSchema $schema;

    private readonly SearchDocument $doc;

    public function __construct(SearchSchemaRegistry $registry, string $siteKey, string $contentType, string $itemId, string $language = 'en')
    {
        $this->schema = $registry->resolve($siteKey, $contentType)
            ?? throw new SearchSchemaException("No schema is declared for {$siteKey}/{$contentType}.");
        $this->doc = new SearchDocument([
            'site_key' => $siteKey,
            'content_type' => $contentType,
            'item_id' => $itemId,
            'language' => $language,
        ]);
    }

    public function display(string $slug, string $url, string $title, ?string $summary = null, ?string $imageUrl = null): self
    {
        $this->doc->fill(['slug' => $slug, 'url' => $url, 'title' => $title, 'summary' => $summary, 'image_url' => $imageUrl]);

        return $this;
    }

    public function text(string $searchText): self
    {
        $this->doc->search_text = $searchText;

        return $this;
    }

    public function dates(DateTimeInterface $publishedAt, DateTimeInterface $updatedAt): self
    {
        $this->doc->published_at = Carbon::instance($publishedAt)->utc();
        $this->doc->updated_at = Carbon::instance($updatedAt)->utc();

        return $this;
    }

    public function place(float $latitude, float $longitude): self
    {
        $this->doc->latitude = $latitude;
        $this->doc->longitude = $longitude;

        return $this;
    }

    public function boost(float $boost): self
    {
        $this->doc->boost = $boost;

        return $this;
    }

    /** Makes the row private: only callers holding this access key see it. */
    public function restrict(string $accessKey): self
    {
        $this->doc->visibility = SearchDocument::VISIBILITY_PRIVATE;
        $this->doc->access_key = $accessKey;

        return $this;
    }

    public function extra(string $name, mixed $value): self
    {
        $extras = $this->doc->extras;
        $extras[$name] = $value;
        $this->doc->extras = $extras;

        return $this;
    }

    public function term(string $name, string ...$values): self
    {
        $cleaned = [];
        foreach ($values as $v) {
            $v = trim($v);
            if ($v === '' || in_array($v, $cleaned, true)) {
                continue;
            }
            if (mb_strlen($v) > self::MAX_TERM_LENGTH) {
                throw new SearchSchemaException("A value of '{$name}' is longer than ".self::MAX_TERM_LENGTH.' characters.');
            }
            $cleaned[] = $v;
        }
        $attr = $this->schema->get($name, SlotKind::Term);
        $this->doc->setSlot(SlotKind::Term, $attr->slot, $cleaned === [] ? null : $cleaned);

        return $this;
    }

    public function number(string $name, int|float|string|null $value): self
    {
        $this->doc->setSlot(SlotKind::Number, $this->schema->get($name, SlotKind::Number)->slot, $value);

        return $this;
    }

    public function date(string $name, ?DateTimeInterface $value): self
    {
        $this->doc->setSlot(SlotKind::Date, $this->schema->get($name, SlotKind::Date)->slot,
            $value === null ? null : Carbon::instance($value)->utc());

        return $this;
    }

    public function flag(string $name, ?bool $value): self
    {
        $this->doc->setSlot(SlotKind::Flag, $this->schema->get($name, SlotKind::Flag)->slot, $value);

        return $this;
    }

    public function build(): SearchDocument
    {
        if (blank($this->doc->title)) {
            throw new LogicException('A search document needs a title. Call display first.');
        }
        $this->doc->published_at ??= Carbon::now('UTC');
        $this->doc->updated_at ??= $this->doc->published_at;

        return $this->doc;
    }
}
