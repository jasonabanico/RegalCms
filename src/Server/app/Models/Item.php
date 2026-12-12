<?php

namespace App\Models;

use App\Enums\ItemStatus;
use App\Enums\ItemVisibility;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Universal CMS content node, analogous to Drupal's node or WordPress's post.
 * Every CMS artifact (user profile, business profile, blog post, wiki entry, CMS page, feed post)
 * is an Item, told apart by content_type. Type-specific fields live in metadata.
 *
 * Carries what RedGraniteCms split across AuditableEntity (identity and audit),
 * ContentEntity (status, visibility, slug, language, publish stamps) and Item.
 *
 * @property string $id
 * @property string $owner_id
 * @property string $content_type
 * @property string $title
 * @property ?string $summary
 * @property ?string $content
 * @property ItemStatus $status
 * @property ItemVisibility $visibility
 * @property ?string $slug
 * @property string $language
 * @property ?string $parent_id
 * @property array $ancestor_ids
 * @property int $sort_order
 * @property array $metadata
 * @property array $tags
 * @property ?\Illuminate\Support\Carbon $published_at
 * @property ?string $published_by
 * @property \Illuminate\Support\Carbon $created_at
 * @property ?string $created_by
 * @property \Illuminate\Support\Carbon $last_modified_at
 * @property ?string $last_modified_by
 */
class Item extends Model
{
    use HasUuids;

    public const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const UPDATED_AT = 'last_modified_at';

    protected $table = 'items';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = [];

    protected $attributes = [
        'status' => 'Draft',
        'visibility' => 'Private',
        'language' => 'en',
        'sort_order' => 0,
        'ancestor_ids' => '[]',
        'metadata' => '{}',
        'tags' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'status' => ItemStatus::class,
            'visibility' => ItemVisibility::class,
            'ancestor_ids' => 'array',
            'metadata' => 'array',
            'tags' => 'array',
            'sort_order' => 'integer',
            'published_at' => 'datetime',
            'created_at' => 'datetime',
            'last_modified_at' => 'datetime',
        ];
    }

    /**
     * Builds a new, unsaved Item. Mirrors Item.Create in RedGraniteCms: required values are guarded,
     * and the slug must be lowercase words separated by hyphens.
     *
     * @param  array{owner_id:string, content_type:string, title:string, summary?:?string, content?:?string,
     *     status?:ItemStatus, visibility?:ItemVisibility, language?:string, slug?:?string, parent_id?:?string,
     *     ancestor_ids?:?array, sort_order?:int, metadata?:?array, tags?:?array, created_by?:?string}  $values
     */
    public static function build(array $values): self
    {
        $item = new self;
        $item->owner_id = self::requireValue($values['owner_id'] ?? '', 'ownerId');
        $item->content_type = self::requireValue($values['content_type'] ?? '', 'contentType');
        $item->title = self::requireValue($values['title'] ?? '', 'title');
        $item->summary = $values['summary'] ?? null;
        $item->content = $values['content'] ?? null;
        $item->status = $values['status'] ?? ItemStatus::Draft;
        $item->visibility = $values['visibility'] ?? ItemVisibility::Private;
        $item->language = self::requireValue($values['language'] ?? 'en', 'language');
        $item->slug = isset($values['slug']) ? self::guardSlug($values['slug']) : null;
        $item->parent_id = $values['parent_id'] ?? null;
        $item->ancestor_ids = array_values($values['ancestor_ids'] ?? []);
        $item->sort_order = $values['sort_order'] ?? 0;
        $item->metadata = $values['metadata'] ?? [];
        $item->tags = self::normaliseTags($values['tags'] ?? []);
        $item->created_by = $values['created_by'] ?? null;
        $item->last_modified_by = $values['created_by'] ?? null;
        $item->stampPublish($values['created_by'] ?? null);

        return $item;
    }

    /**
     * Applies an edit. Title, summary and content are always replaced; every other value changes only
     * when given (not null), as in Item.Update.
     */
    public function applyUpdate(array $values, ?string $modifiedBy = null): self
    {
        $this->title = self::requireValue($values['title'] ?? '', 'title');
        $this->summary = $values['summary'] ?? null;
        $this->content = $values['content'] ?? null;

        if (isset($values['status'])) {
            $this->status = $values['status'];
        }
        if (isset($values['visibility'])) {
            $this->visibility = $values['visibility'];
        }
        if (isset($values['language'])) {
            $this->language = self::requireValue($values['language'], 'language');
        }
        if (isset($values['slug'])) {
            $this->slug = self::guardSlug($values['slug']);
        }
        if (isset($values['content_type'])) {
            $this->content_type = self::requireValue($values['content_type'], 'contentType');
        }
        if (isset($values['parent_id'])) {
            $this->parent_id = $values['parent_id'];
        }
        if (isset($values['ancestor_ids'])) {
            $this->ancestor_ids = array_values($values['ancestor_ids']);
        }
        if (isset($values['sort_order'])) {
            $this->sort_order = $values['sort_order'];
        }
        if (isset($values['metadata'])) {
            $this->metadata = $values['metadata'];
        }
        if (isset($values['tags'])) {
            $this->tags = self::normaliseTags($values['tags']);
        }

        $this->last_modified_by = $modifiedBy;
        $this->stampPublish($modifiedBy);

        return $this;
    }

    /** Moves to Published. PublishedAt and PublishedBy are set on first publish only. */
    public function publish(?string $publishedBy = null): self
    {
        $this->status = ItemStatus::Published;
        $this->last_modified_by = $publishedBy;
        $this->stampPublish($publishedBy);

        return $this;
    }

    public function archive(?string $modifiedBy = null): self
    {
        $this->status = ItemStatus::Archived;
        $this->last_modified_by = $modifiedBy;

        return $this;
    }

    /** Adds a tag if not already present (case-insensitive). */
    public function addTag(string $tag, ?string $modifiedBy = null): self
    {
        $this->tags = self::normaliseTags([...$this->tags, $tag]);
        $this->last_modified_by = $modifiedBy;

        return $this;
    }

    /** Removes a tag if present (case-insensitive). */
    public function removeTag(string $tag, ?string $modifiedBy = null): self
    {
        $kept = array_values(array_filter($this->tags, fn (string $t) => strcasecmp($t, $tag) !== 0));
        if (count($kept) !== count($this->tags)) {
            $this->tags = $kept;
            $this->last_modified_by = $modifiedBy;
        }

        return $this;
    }

    /** Sets a top-level metadata key, or removes it when the value is null. */
    public function setMetadata(string $key, mixed $value, ?string $modifiedBy = null): self
    {
        $metadata = $this->metadata;
        if ($value === null) {
            unset($metadata[$key]);
        } else {
            $metadata[$key] = $value;
        }
        $this->metadata = $metadata;
        $this->last_modified_by = $modifiedBy;

        return $this;
    }

    public function getMetadata(string $key): mixed
    {
        return $this->metadata[$key] ?? null;
    }

    /**
     * Records the first publish. RedGraniteCms only stamped PublishedAt through Publish(); here any
     * move to Published stamps it, so items published from the admin form get a publish date too.
     */
    private function stampPublish(?string $by): void
    {
        if ($this->status === ItemStatus::Published && $this->published_at === null) {
            $this->published_at = now();
            $this->published_by = $by;
        }
    }

    /** @return string[] Tags with case-insensitive duplicates removed, first spelling kept. */
    private static function normaliseTags(array $tags): array
    {
        $seen = [];
        foreach ($tags as $tag) {
            $tag = (string) $tag;
            $key = mb_strtolower($tag);
            if (! array_key_exists($key, $seen)) {
                $seen[$key] = $tag;
            }
        }

        return array_values($seen);
    }

    private static function requireValue(?string $value, string $name): string
    {
        if ($value === null || trim($value) === '') {
            throw new InvalidArgumentException("Value cannot be null or empty. (Parameter '{$name}')");
        }

        return $value;
    }

    private static function guardSlug(string $value): string
    {
        self::requireValue($value, 'slug');
        if (! preg_match(self::SLUG_PATTERN, $value)) {
            throw new InvalidArgumentException("Slug must be lowercase alphanumeric words separated by hyphens. (Parameter 'slug')");
        }

        return $value;
    }
}
