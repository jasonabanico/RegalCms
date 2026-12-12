<?php

namespace App\Search;

enum SearchSort: string
{
    case Relevance = 'RELEVANCE';
    case Newest = 'NEWEST';
    case Oldest = 'OLDEST';
    case Updated = 'UPDATED';
}
