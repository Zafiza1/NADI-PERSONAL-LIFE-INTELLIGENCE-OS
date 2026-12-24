<?php

namespace App\Shared;

use Carbon\CarbonInterface;

final class Recurrence
{
    public const RULES = ['daily', 'weekly', 'monthly', 'yearly'];

    /**
     * The first occurrence after $from that is not before $notBefore.
     * $day is the intended day of month, so "every 31st" returns to the 31st after February.
     */
    public static function next(CarbonInterface $from, string $rule, int $day, ?CarbonInterface $notBefore = null): string
    {
        $from = $from->toImmutable()->startOfDay();
        $floor = $notBefore?->toDateString() ?? '';
        for ($i = 1; ; $i++) {
            $date = match ($rule) {
                'daily' => $from->addDays($i),
                'weekly' => $from->addWeeks($i),
                'monthly' => self::onDay($from->startOfMonth()->addMonths($i), $day),
                'yearly' => self::onDay($from->startOfMonth()->addYears($i), $day),
            };
            if ($date->toDateString() >= $floor) {
                return $date->toDateString();
            }
        }
    }

    private static function onDay(CarbonInterface $month, int $day): CarbonInterface
    {
        return $month->setDay(min($day, $month->daysInMonth));
    }
}
