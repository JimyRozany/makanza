<?php

namespace App\Enums;

enum LocationType: string
{
    case Country = 'country';
    case Region = 'region';
    case City = 'city';
    case District = 'district';
    case Neighborhood = 'neighborhood';

    /** Depth in the hierarchy; a child must have a higher rank than its parent. */
    public function rank(): int
    {
        return match ($this) {
            self::Country => 1,
            self::Region => 2,
            self::City => 3,
            self::District => 4,
            self::Neighborhood => 5,
        };
    }
}
