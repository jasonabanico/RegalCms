<?php

namespace App\Console\Commands;

use App\Search\SearchSchemaRegistry;
use App\Search\SearchSlotIndexes;
use Illuminate\Console\Command;

class SearchIndexes extends Command
{
    protected $signature = 'search:indexes';

    protected $description = 'Create indexes for the search slots the configured schemas use';

    public function handle(SearchSchemaRegistry $schemas): int
    {
        $created = SearchSlotIndexes::apply($schemas);
        $this->info($created === [] ? 'Search slot indexes are up to date.' : 'Created: '.implode(', ', $created));

        return self::SUCCESS;
    }
}
