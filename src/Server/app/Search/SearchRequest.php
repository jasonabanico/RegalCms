<?php

namespace App\Search;

use DateTimeInterface;

/**
 * A search. Filters name schema attributes, never columns; the SQL builder resolves the column per
 * content type.
 *
 * @phpstan-type TermFilter array{attribute:string, anyOf:string[]}
 * @phpstan-type RangeFilter array{attribute:string, min?:int|float|string|null, max?:int|float|string|null}
 * @phpstan-type DateRangeFilter array{attribute:string, from?:?DateTimeInterface, to?:?DateTimeInterface}
 * @phpstan-type FlagFilter array{attribute:string, value:bool}
 * @phpstan-type GeoFilter array{latitude:float, longitude:float, radiusMetres:float}
 * @phpstan-type NumberSort array{attribute:string, descending?:bool}
 */
final class SearchRequest
{
    /**
     * @param  ?string[]  $contentTypes
     * @param  TermFilter[]  $terms
     * @param  RangeFilter[]  $ranges
     * @param  DateRangeFilter[]  $dateRanges
     * @param  FlagFilter[]  $flags
     * @param  ?GeoFilter  $near
     * @param  ?NumberSort  $orderByNumber
     * @param  string[]  $accessKeys  Private rows whose access key is listed here are included.
     */
    public function __construct(
        public readonly string $siteKey,
        public readonly ?string $text = null,
        public readonly ?array $contentTypes = null,
        public readonly ?string $language = null,
        public readonly array $terms = [],
        public readonly array $ranges = [],
        public readonly array $dateRanges = [],
        public readonly array $flags = [],
        public readonly ?array $near = null,
        public readonly SearchSort $sort = SearchSort::Relevance,
        public readonly ?array $orderByNumber = null,
        public readonly array $accessKeys = [],
        public readonly int $skip = 0,
        public readonly int $take = 20,
    ) {}
}
