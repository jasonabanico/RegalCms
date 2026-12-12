<?php

namespace App\Search;

use Illuminate\Database\Eloquent\Model;

/**
 * One row of the derived search index, for one searchable thing on one site in one language.
 * The table is rebuildable from source data (see MySqlSearchIndex::reindexSite).
 *
 * Generic filter slots: term1-10 (JSON string arrays), num1-10 (decimal), date1-5 (UTC datetime),
 * flag1-5 (boolean). extras holds display-only values for result cards and is never filtered.
 *
 * @property string $site_key
 * @property string $item_id
 * @property string $language
 * @property string $content_type
 * @property string $slug
 * @property string $url
 * @property string $title
 * @property ?string $summary
 * @property ?string $image_url
 * @property string $search_text
 * @property ?float $latitude
 * @property ?float $longitude
 * @property float $boost
 * @property string $visibility
 * @property ?string $access_key
 * @property \Illuminate\Support\Carbon $published_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property array $extras
 */
class SearchDocument extends Model
{
    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_PRIVATE = 'private';

    protected $table = 'search_documents';

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = [];

    protected $attributes = [
        'language' => 'en',
        'slug' => '',
        'url' => '',
        'search_text' => '',
        'boost' => 1,
        'visibility' => self::VISIBILITY_PUBLIC,
        'extras' => '{}',
    ];

    protected function casts(): array
    {
        $casts = [
            'latitude' => 'float',
            'longitude' => 'float',
            'boost' => 'float',
            'published_at' => 'datetime',
            'updated_at' => 'datetime',
            'extras' => 'array',
        ];
        foreach (SlotKind::Term->columns() as $c) {
            $casts[$c] = 'array';
        }
        foreach (SlotKind::Number->columns() as $c) {
            $casts[$c] = 'decimal:4';
        }
        foreach (SlotKind::Date->columns() as $c) {
            $casts[$c] = 'datetime';
        }
        foreach (SlotKind::Flag->columns() as $c) {
            $casts[$c] = 'boolean';
        }

        return $casts;
    }

    public function setSlot(SlotKind $kind, int $slot, mixed $value): void
    {
        if ($slot < 1 || $slot > $kind->slots()) {
            throw new \OutOfRangeException("{$kind->name} slot must be 1 to {$kind->slots()}.");
        }
        $this->setAttribute($kind->column($slot), $value);
    }

    public function getSlot(SlotKind $kind, int $slot): mixed
    {
        if ($slot < 1 || $slot > $kind->slots()) {
            throw new \OutOfRangeException("{$kind->name} slot must be 1 to {$kind->slots()}.");
        }

        return $this->getAttribute($kind->column($slot));
    }
}
