<?php

namespace App\Ledger;

use DateTimeInterface;

final class LedgerQuery
{
    public function __construct(
        public readonly string $kind,
        public readonly ?string $key = null,
        public readonly ?string $subjectItemId = null,
        public readonly ?DateTimeInterface $from = null,
        public readonly ?DateTimeInterface $to = null,
        public readonly int $skip = 0,
        public readonly int $take = 100,
        public readonly bool $newestFirst = true,
    ) {}
}
