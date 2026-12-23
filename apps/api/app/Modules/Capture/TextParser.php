<?php

namespace App\Modules\Capture;

use Carbon\CarbonImmutable;

/** Finds amounts and dates in short Indonesian or English text. Deterministic: same text, same answer. */
final class TextParser
{
    private const AMOUNT = '/(?<![\p{L}\d])(?<cur>rp\.?|idr)?\s*(?<num>\d[\d.,]*)\s*(?<unit>ribu|rb|k|juta|jt)?(?![\p{L}\d])/iu';

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7,
        'agu' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];

    private const WEEKDAYS = ['senin' => 1, 'monday' => 1, 'selasa' => 2, 'tuesday' => 2, 'rabu' => 3, 'wednesday' => 3,
        'kamis' => 4, 'thursday' => 4, 'jumat' => 5, 'jum\'at' => 5, 'friday' => 5, 'sabtu' => 6, 'saturday' => 6, 'minggu' => 7, 'sunday' => 7];

    /** @return array{amount: int, text: string, explicit: bool}|null whole rupiah; explicit = had "Rp" or a unit */
    public static function amount(string $text): ?array
    {
        $plain = null;
        preg_match_all(self::AMOUNT, $text, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $value = self::toInteger(rtrim($m['num'], '.,'), mb_strtolower($m['unit'] ?? ''));
            if ($value === null || $value < 1) {
                continue;
            }
            $found = ['amount' => $value, 'text' => trim($m[0]), 'explicit' => $m['cur'] !== '' || ($m['unit'] ?? '') !== ''];
            if ($found['explicit']) {
                return $found;
            }
            if ($value >= 500) {
                $plain ??= $found;
            }
        }

        return $plain;
    }

    /** All amounts mentioned, used to check that an AI did not make one up. @return list<int> */
    public static function allAmounts(string $text): array
    {
        preg_match_all(self::AMOUNT, $text, $matches, PREG_SET_ORDER);

        return array_values(array_filter(array_map(
            fn ($m) => self::toInteger(rtrim($m['num'], '.,'), mb_strtolower($m['unit'] ?? '')), $matches)));
    }

    private static function toInteger(string $num, string $unit): ?int
    {
        $multiplier = match ($unit) {
            'ribu', 'rb', 'k' => 1000, 'juta', 'jt' => 1_000_000, default => 1
        };
        // With a unit, a separator is a decimal point ("1,5jt") unless it groups thousands ("1.500rb").
        if ($multiplier > 1 && preg_match('/^(\d{1,9})[.,](\d{1,2})$/', $num, $m)) {
            return (int) $m[1] * $multiplier + intdiv((int) $m[2] * $multiplier, 10 ** strlen($m[2]));
        }
        $digits = preg_replace('/[.,]00$/', '', $num);   // "25.000,00"
        $digits = preg_replace('/[.,]/', '', $digits);

        return strlen($digits) <= 12 ? (int) $digits * $multiplier : null;
    }

    /** @return array{date: string, text: string}|null */
    public static function date(string $text, CarbonImmutable $today): ?array
    {
        $words = [
            'kemarin lusa' => -2, 'hari ini' => 0, 'malam ini' => 0, 'pagi ini' => 0, 'tadi' => 0, 'today' => 0, 'tonight' => 0,
            'kemarin' => -1, 'yesterday' => -1, 'besok lusa' => 2, 'lusa' => 2, 'besok' => 1, 'tomorrow' => 1,
            'minggu depan' => 7, 'next week' => 7,
        ];
        foreach ($words as $word => $offset) {
            if (preg_match("/\b$word\b/iu", $text, $m)) {
                return ['date' => $today->addDays($offset)->toDateString(), 'text' => $m[0]];
            }
        }
        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $text, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return ['date' => $m[0], 'text' => $m[0]];
        }
        if (preg_match('/\b(\d{1,3})\s+(hari|days?|minggu|weeks?)\s+(lagi|from now)\b/iu', $text, $m)) {
            $days = (int) $m[1] * (preg_match('/minggu|week/i', $m[2]) ? 7 : 1);

            return ['date' => $today->addDays($days)->toDateString(), 'text' => $m[0]];
        }
        $months = 'jan(?:uari|uary)?|feb(?:ruari|ruary)?|mar(?:et|ch)?|apr(?:il)?|mei|may|jun[ie]?|jul[iy]?|agu(?:stus)?|aug(?:ust)?|sep(?:tember)?|o[kc]t(?:ober)?|nov(?:ember)?|de[sc](?:ember)?';
        if (preg_match("/\b(\d{1,2})\s+($months)\b(?:\s+(\d{4}))?/iu", $text, $m)) {
            $month = self::MONTHS[mb_strtolower(mb_substr($m[2], 0, 3))];
            $year = (int) ($m[3] ?? $today->year);
            if (checkdate($month, (int) $m[1], $year)) {
                $date = $today->setDate($year, $month, (int) $m[1]);
                if (! isset($m[3]) && $date->lt($today->subMonths(6))) {
                    $date = $date->addYear(); // "5 Januari" written in December
                }

                return ['date' => $date->toDateString(), 'text' => $m[0]];
            }
        }
        // "minggu" is also "week": only treat weekday names as dates when introduced by hari/on/...
        if (preg_match('/\b(?:hari|on|by|sebelum|next)\s+('.implode('|', array_keys(self::WEEKDAYS)).')\b/iu', $text, $m)
            || preg_match('/\b((?!minggu)(?:'.implode('|', array_keys(self::WEEKDAYS)).'))\b/iu', $text, $m)) {
            $ahead = (self::WEEKDAYS[mb_strtolower($m[1])] - $today->isoWeekday() + 7) % 7 ?: 7;

            return ['date' => $today->addDays($ahead)->toDateString(), 'text' => $m[0]];
        }

        return null;
    }
}
