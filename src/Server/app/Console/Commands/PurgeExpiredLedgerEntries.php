<?php

namespace App\Console\Commands;

use App\Ledger\Ledger;
use Illuminate\Console\Command;

class PurgeExpiredLedgerEntries extends Command
{
    protected $signature = 'ledger:purge';

    protected $description = 'Delete ledger entries whose retention date has passed';

    public function handle(Ledger $ledger): int
    {
        $deleted = $ledger->purgeExpired();
        $this->info("Deleted {$deleted} expired ledger entries.");

        return self::SUCCESS;
    }
}
