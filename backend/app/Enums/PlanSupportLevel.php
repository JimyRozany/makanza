<?php

namespace App\Enums;

/** Stage R D92, D97: support priority included in a plan. */
enum PlanSupportLevel: string
{
    case Normal = 'normal';
    case Priority = 'priority';
    case Premium = 'premium';
}
