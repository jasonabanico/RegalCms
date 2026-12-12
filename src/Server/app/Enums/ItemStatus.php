<?php

namespace App\Enums;

/** Draft → Published → Archived content lifecycle. */
enum ItemStatus: string
{
    case Draft = 'Draft';
    case Published = 'Published';
    case Archived = 'Archived';

    /** Case-insensitive lookup by name, as the .NET Enum.TryParse(ignoreCase) did. */
    public static function tryParse(?string $value): ?self
    {
        if ($value === null) {
            return null;
        }
        foreach (self::cases() as $case) {
            if (strcasecmp($case->value, $value) === 0) {
                return $case;
            }
        }

        return null;
    }
}
