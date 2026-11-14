<?php

namespace App\Enums;

/** Lifecycle of properties and units: records are archived, never hard-deleted. */
enum RecordStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
