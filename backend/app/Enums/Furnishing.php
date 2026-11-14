<?php

namespace App\Enums;

enum Furnishing: string
{
    case Unfurnished = 'unfurnished';
    case PartiallyFurnished = 'partially_furnished';
    case Furnished = 'furnished';
}
