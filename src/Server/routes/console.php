<?php

use Illuminate\Support\Facades\Schedule;

// Ledger retention: the counterpart of LedgerRetentionService. Run `php artisan schedule:work`
// (or the cron line for schedule:run) so this fires.
Schedule::command('ledger:purge')->daily();
