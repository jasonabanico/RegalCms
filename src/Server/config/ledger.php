<?php

/*
| Ledger kinds this site accepts. An entry of an unregistered kind is refused.
|
| Options per kind:
|   require_subject, require_key, require_number, require_text  (bool)
|   required_data   string[]  keys that must be present in data
|   retention_days  int       entries expire this many days after they occurred; `php artisan ledger:purge` deletes them
|   validate        class-string of an invokable taking a LedgerDraft and returning string[] of problems
|
| Examples:
|   'fx-rate' => ['require_key' => true, 'require_number' => true],
|   'enquiry' => ['require_key' => true, 'required_data' => ['email'], 'retention_days' => 730],
*/

return [
    'kinds' => [
        'audit' => ['require_key' => true],
    ],
];
