<?php

namespace App\Enums;

/**
 * 繰り返しで作った日の状態。スキップした日も記録として残し、作り直さない。
 */
enum RoutineRepeatOccurrenceStatus: string
{
    case Active = 'active';
    case Skipped = 'skipped';
}
