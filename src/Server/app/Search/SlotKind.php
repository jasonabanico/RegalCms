<?php

namespace App\Search;

/** The four kinds of generic filter slot on a search row. */
enum SlotKind: string
{
    case Term = 'term';
    case Number = 'number';
    case Date = 'date';
    case Flag = 'flag';

    /** Slots allocated up front, so a new filter needs no migration. */
    public function slots(): int
    {
        return match ($this) {
            self::Term, self::Number => 10,
            self::Date, self::Flag => 5,
        };
    }

    public function column(int $slot): string
    {
        return match ($this) {
            self::Term => "term{$slot}",
            self::Number => "num{$slot}",
            self::Date => "date{$slot}",
            self::Flag => "flag{$slot}",
        };
    }

    /** @return string[] Every column of this kind. */
    public function columns(): array
    {
        return array_map(fn (int $s) => $this->column($s), range(1, $this->slots()));
    }
}
