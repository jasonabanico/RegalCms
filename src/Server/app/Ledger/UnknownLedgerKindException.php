<?php

namespace App\Ledger;

use RuntimeException;

final class UnknownLedgerKindException extends RuntimeException
{
    public function __construct(public readonly string $kind)
    {
        parent::__construct("Ledger kind '{$kind}' is not registered.");
    }
}
