<?php

namespace App\Search;

/** A named filter attribute bound to one slot. */
final class SearchAttribute
{
    public function __construct(
        public readonly string $name,
        public readonly SlotKind $kind,
        public readonly int $slot,
        public readonly ?string $label = null,
    ) {}

    public function column(): string
    {
        return $this->kind->column($this->slot);
    }
}
