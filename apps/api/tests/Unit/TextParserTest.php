<?php

namespace Tests\Unit;

use App\Modules\Capture\TextParser;
use App\Modules\Finance\Money;
use App\Modules\Growth\HabitService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TextParserTest extends TestCase
{
    public static function amounts(): array
    {
        return [
            ['I spent Rp25000 on lunch today', 25000], ['makan siang 25rb', 25000], ['makan 25 ribu', 25000],
            ['gaji 7,5jt', 7_500_000], ['gaji 7.5 juta', 7_500_000], ['beli meja Rp1.250.000', 1_250_000],
            ['bayar 12.500', 12500], ['bayar Rp25.000,00', 25000], ['kopi 18k', 18000], ['rapat jam 15', null], ['beli 2 buku 90rb', 90000],
        ];
    }

    #[DataProvider('amounts')]
    public function test_reads_amounts(string $text, ?int $expected): void
    {
        $this->assertSame($expected, TextParser::amount($text)['amount'] ?? null);
    }

    public static function dates(): array
    {
        return [
            ['bayar listrik besok', '2026-06-11'], ['kemarin makan', '2026-06-09'], ['kemarin lusa makan', '2026-06-08'], ['rapat lusa', '2026-06-12'],
            ['kirim laporan 3 hari lagi', '2026-06-13'], ['ulang tahun 25 Desember', '2026-12-25'], ['servis 5 Januari', '2026-01-05'],
            ['kumpul hari jumat', '2026-06-12'], ['rapat senin', '2026-06-15'], ['minggu depan libur', '2026-06-17'],
            ['due 2026-07-01', '2026-07-01'], ['due 2026-02-31', null], ['tanpa tanggal', null], ['olahraga tiap minggu', null],
        ];
    }

    #[DataProvider('dates')]
    public function test_reads_dates(string $text, ?string $expected): void
    {
        $this->assertSame($expected, TextParser::date($text, CarbonImmutable::parse('2026-06-10', 'Asia/Jakarta'))['date'] ?? null);
    }

    public function test_a_january_date_written_in_december_means_next_year(): void
    {
        $this->assertSame('2027-01-05', TextParser::date('servis 5 Januari', CarbonImmutable::parse('2026-12-20'))['date']);
    }

    public function test_formats_money_without_floats(): void
    {
        $this->assertSame('Rp1.250.000', Money::format(1250000, 'IDR'));
        $this->assertSame('-Rp500', Money::format(-500, 'IDR'));
        $this->assertSame('USD 1.234,05', Money::format(123405, 'USD'));
        $this->assertSame('USD 0,05', Money::format(5, 'USD'));
    }

    public function test_streak_skips_unscheduled_days_and_does_not_punish_an_unfinished_today(): void
    {
        $today = CarbonImmutable::parse('2026-06-10'); // Wednesday
        $done = ['2026-06-08' => true, '2026-06-05' => true, '2026-06-03' => true];
        $this->assertSame(3, HabitService::streak([1, 3, 5], $done, $today));
        $this->assertSame(4, HabitService::streak([1, 3, 5], $done + ['2026-06-10' => true], $today));
        $this->assertSame(0, HabitService::streak([1, 2, 3, 4, 5, 6, 7], ['2026-06-08' => true], $today));
    }
}
