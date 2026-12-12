<?php

namespace App\Search;

/** A built search: the page query and the count query, each with its positional bindings. */
final class SearchSql
{
    public function __construct(
        public readonly string $select,
        public readonly array $selectBindings,
        public readonly string $count,
        public readonly array $countBindings,
    ) {}
}
