<?php

namespace App\Shared;

use Carbon\CarbonImmutable;

/** Dates of repeating records. The anchor day keeps "the 31st" from sliding to the 28th after February. */
final class Recurrence
{
    public const FREQUENCIES = ['daily', 'weekdays', 'weekly', 'monthly', 'yearly'];

    public static function next(CarbonImmutable $date, string $frequency, int $anchorDay): CarbonImmutable
    {
        return match ($frequency) {
            'daily' => $date->addDay(),
            'weekdays' => $date->addWeekday(),
            'weekly' => $date->addWeek(),
            'monthly' => self::onDay($date->startOfMonth()->addMonth(), $anchorDay),
            'yearly' => self::onDay($date->startOfMonth()->addYear(), $anchorDay),
        };
    }

    private static function onDay(CarbonImmutable $month, int $day): CarbonImmutable
    {
        return $month->setDay(min($day, $month->daysInMonth));
    }
}
