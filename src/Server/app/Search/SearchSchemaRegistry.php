<?php

namespace App\Search;

final class SearchSchemaRegistry
{
    /** @var array<string, SearchTypeSchema> keyed "site\0type" */
    private array $schemas = [];

    /** @param SearchTypeSchema[] $schemas */
    public function __construct(array $schemas)
    {
        foreach ($schemas as $schema) {
            $this->schemas[$schema->siteKey."\0".$schema->contentType] = $schema;
        }
    }

    public static function build(): SearchSchemaBuilder
    {
        return new SearchSchemaBuilder;
    }

    /** @param array<string, array<string, array<string, array>>> $sites */
    public static function fromConfig(array $sites): self
    {
        $builder = self::build();
        foreach ($sites as $siteKey => $types) {
            $site = $builder->forSite((string) $siteKey);
            foreach ($types as $contentType => $attributes) {
                $site->forType((string) $contentType, function (TypeSchemaBuilder $t) use ($attributes) {
                    foreach ($attributes as $name => $spec) {
                        $kind = SlotKind::tryFrom($spec[0] ?? '')
                            ?? throw new SearchSchemaException("Attribute '{$name}' has an unknown slot kind.");
                        $t->add($kind, (int) ($spec[1] ?? 0), (string) $name, $spec[2] ?? null);
                    }
                });
            }
        }

        return $builder->create();
    }

    /** @return SearchTypeSchema[] */
    public function all(): array
    {
        return array_values($this->schemas);
    }

    /** @return SearchTypeSchema[] */
    public function forSite(string $siteKey): array
    {
        return array_values(array_filter($this->schemas, fn (SearchTypeSchema $s) => $s->siteKey === $siteKey));
    }

    /** The exact schema for the type, else the site's any-type schema, else null. */
    public function resolve(string $siteKey, string $contentType): ?SearchTypeSchema
    {
        return $this->schemas[$siteKey."\0".$contentType]
            ?? $this->schemas[$siteKey."\0".SearchTypeSchema::ANY_TYPE]
            ?? null;
    }
}
