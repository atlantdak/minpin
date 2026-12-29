<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Enums;

enum ScheduleType: string
{
    case Work = 'work';
    case Break = 'break';
    case Lunch = 'lunch';
    case DayOff = 'day_off';

    public function isWorkingTime(): bool
    {
        return $this === self::Work;
    }
}
