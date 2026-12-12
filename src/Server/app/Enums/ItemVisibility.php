<?php

namespace App\Enums;

enum ItemVisibility: string
{
    /** Visible to everyone, including anonymous users. */
    case Public = 'Public';

    /** Visible to any authenticated user. */
    case Authenticated = 'Authenticated';

    /** Visible only to explicitly granted users/roles (ACL-controlled). */
    case Restricted = 'Restricted';

    /** Visible only to the owner. */
    case Private = 'Private';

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
