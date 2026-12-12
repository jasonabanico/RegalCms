<?php

namespace App\Search;

use InvalidArgumentException;

final class SiteSchemaBuilder
{
    public function __construct(private readonly SearchSchemaBuilder $owner, private readonly string $siteKey) {}

    /** @param callable(TypeSchemaBuilder): mixed $declare */
    public function forType(string $contentType, callable $declare): self
    {
        if (trim($contentType) === '') {
            throw new InvalidArgumentException('Content type is required.');
        }
        $type = new TypeSchemaBuilder($this->siteKey, $contentType);
        $declare($type);
        $this->owner->add($type->create());

        return $this;
    }

    /** @param callable(TypeSchemaBuilder): mixed $declare */
    public function forAnyType(callable $declare): self
    {
        return $this->forType(SearchTypeSchema::ANY_TYPE, $declare);
    }

    public function done(): SearchSchemaBuilder
    {
        return $this->owner;
    }
}
