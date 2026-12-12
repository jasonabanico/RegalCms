<?php

namespace App\Search;

/** The attributes one content type on one site exposes. Content type '*' covers any undeclared type. */
final class SearchTypeSchema
{
    public const ANY_TYPE = '*';

    /** @var array<string, SearchAttribute> */
    private array $byName = [];

    /** @param SearchAttribute[] $attributes */
    public function __construct(
        public readonly string $siteKey,
        public readonly string $contentType,
        public readonly array $attributes,
    ) {
        foreach ($attributes as $attribute) {
            $this->byName[$attribute->name] = $attribute;
        }
    }

    public function find(string $name): ?SearchAttribute
    {
        return $this->byName[$name] ?? null;
    }

    public function get(string $name, SlotKind $kind): SearchAttribute
    {
        $attribute = $this->byName[$name]
            ?? throw new SearchSchemaException("Attribute '{$name}' is not declared for {$this->siteKey}/{$this->contentType}.");
        if ($attribute->kind !== $kind) {
            throw new SearchSchemaException("Attribute '{$name}' on {$this->siteKey}/{$this->contentType} is a {$attribute->kind->name} attribute, not {$kind->name}.");
        }

        return $attribute;
    }
}
