<?php

namespace App\Ledger;

use DateTimeInterface;

/** What a caller asks to append. Kind must be registered. */
final class LedgerDraft
{
    public function __construct(
        public readonly string $kind,
        public readonly ?string $subjectItemId = null,
        public readonly ?string $key = null,
        public readonly ?DateTimeInterface $occurredAt = null,
        public readonly int|float|string|null $number = null,
        public readonly ?string $text = null,
        public readonly ?array $data = null,
        public readonly ?string $actorId = null,
        public readonly ?DateTimeInterface $expiresAt = null,
    ) {}
}
