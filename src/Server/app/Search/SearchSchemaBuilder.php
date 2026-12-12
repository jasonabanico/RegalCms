<?php

namespace App\Search;

use InvalidArgumentException;

final class SearchSchemaBuilder
{
    /** @var SearchTypeSchema[] */
    private array $schemas = [];

    public function forSite(string $siteKey): SiteSchemaBuilder
    {
        if (trim($siteKey) === '') {
            throw new InvalidArgumentException('Site key is required.');
        }

        return new SiteSchemaBuilder($this, $siteKey);
    }

    public function add(SearchTypeSchema $schema): void
    {
        foreach ($this->schemas as $existing) {
            if ($existing->siteKey === $schema->siteKey && $existing->contentType === $schema->contentType) {
                throw new SearchSchemaException("A schema for {$schema->siteKey}/{$schema->contentType} is already declared.");
            }
        }
        $this->schemas[] = $schema;
    }

    public function create(): SearchSchemaRegistry
    {
        return new SearchSchemaRegistry($this->schemas);
    }
}
