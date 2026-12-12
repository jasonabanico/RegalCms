<?php

namespace App\Ledger;

use RuntimeException;

final class LedgerValidationException extends RuntimeException
{
    /** @param string[] $problems */
    public function __construct(public readonly string $kind, public readonly array $problems)
    {
        parent::__construct("Ledger entry of kind '{$kind}' is not valid: ".implode(' ', $problems));
    }
}
