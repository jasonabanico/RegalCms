<?php

namespace App\Console\Commands;

use App\Search\ItemSearchSync;
use Illuminate\Console\Command;

class SearchReindex extends Command
{
    protected $signature = 'search:reindex';

    protected $description = "Rebuild this site's search rows from every Item";

    public function handle(ItemSearchSync $sync): int
    {
        $this->info('Indexed '.$sync->reindexAll().' items.');

        return self::SUCCESS;
    }
}
