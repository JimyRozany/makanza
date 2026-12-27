<?php

namespace App\Enums;

/** Stage R D92, D96: listing statistics included in a plan. */
enum PlanStatsLevel: string
{
    case None = 'none';
    case Basic = 'basic';
    case Detailed = 'detailed';
    case Advanced = 'advanced';
}
