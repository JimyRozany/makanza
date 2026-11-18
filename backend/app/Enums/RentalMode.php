<?php

namespace App\Enums;

enum RentalMode: string
{
    case WholeUnit = 'whole_unit';
    case PerRoom = 'per_room';
    case PerBed = 'per_bed';
}
