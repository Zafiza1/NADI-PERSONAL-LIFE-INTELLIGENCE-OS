<?php

namespace Tests\Unit;

use App\Modules\Finance\Import\StatementParser;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StatementParserTest extends TestCase
{
    private function read(string $csv, int $exponent = 0, ?array $columns = null): array
    {
        return (new StatementParser)->parse($csv, $exponent, CarbonImmutable::parse('2026-06-10'), $columns);
    }

    /** Layouts modelled on common exports; each says: Rp1.250.000 out on 31 May, Rp7.500.000 in on 1 June. */
    public static function dialects(): array
    {
        return [
            'preamble, no year, DB/CR suffix' => ["Informasi Rekening\nNo. rekening,:,'1234567890\nPeriode,:,01/05/2026 - 01/06/2026\n\nTanggal,Keterangan,Cabang,Jumlah,,Saldo\n'31/05,TRSF KOS,'0000,\"1,250,000.00\",DB,\"5,000,000.00\"\n'01/06,GAJI,'0000,\"7,500,000.00\",CR,\"12,500,000.00\"\nSaldo Awal,:,\"6,250,000.00\"\n"],
            'semicolon, Indonesian numbers, two columns' => ["Tanggal;Uraian;Debet;Kredit;Saldo\n31/05/2026;TRSF KOS;1.250.000,00;0,00;5.000.000,00\n01/06/2026;GAJI;0,00;7.500.000,00;12.500.000,00\n"],
            'ISO date with time, signed amount' => ["\xEF\xBB\xBFTransaction Date,Description,Amount\n2026-05-31 10:20:00,TRSF KOS,-1250000\n2026-06-01 08:00:00,GAJI,7500000\n"],
            'tabs, month names, direction column' => ["Tgl\tKeterangan\tNominal\tD/K\n31 Mei 2026\tTRSF KOS\tRp 1.250.000\tD\n1-Jun-26\tGAJI\tRp 7.500.000\tK\n"],
            'month first' => ["Date,Details,Debit,Credit\n5/31/2026,TRSF KOS,1250000,\n6/1/2026,GAJI,,7500000\n"],
            'suffix on the amount' => ["Tgl,Berita,Mutasi\n31/05/2026,TRSF KOS,\"1,250,000.00 DB\"\n01/06/2026,GAJI,\"7,500,000.00 CR\"\n"],
        ];
    }

    #[DataProvider('dialects')]
    public function test_reads_bank_dialects(string $csv): void
    {
        $rows = array_map(fn ($r) => [$r['date'], $r['direction'], $r['amount_minor'], $r['description']], $this->read($csv)['rows']);
        $this->assertSame([['2026-05-31', 'out', 1250000, 'TRSF KOS'], ['2026-06-01', 'in', 7500000, 'GAJI']], $rows);
    }

    public function test_amounts_keep_the_currency_precision_without_floats(): void
    {
        $amounts = fn ($e) => array_column($this->read("Tanggal;Keterangan;Debet;Kredit\n01/06/2026;a;1.234,56;\n01/06/2026;b;0,29;\n01/06/2026;c;1.234;\n", $e)['rows'], 'amount_minor');
        $this->assertSame([123456, 29, 123400], $amounts(2));
        $this->assertSame([1235, 1234], $amounts(0)); // Rp0,29 rounds to nothing and is reported instead
    }

    public function test_lines_it_cannot_read_are_reported_not_guessed(): void
    {
        $r = $this->read("Tanggal,Keterangan,Jumlah\n31/02/2026,Tanggal mustahil,5000 DB\n01/06/2026,Tanpa arah,5000\n01/06/2026,Baik,5000 DB\n");
        $this->assertCount(1, $r['rows']);
        $this->assertSame(['Tanggal tidak terbaca', 'Tidak jelas uang masuk atau keluar'], array_column($r['skipped'], 'reason'));
        $this->assertSame(2, $r['skipped'][0]['line']);
    }

    public function test_a_year_is_inferred_from_today(): void
    {
        $this->assertSame(['2025-12-31', '2026-06-10'], array_column($this->read("Tgl,Ket,Jumlah\n31/12,a,5 DB\n10/06,b,5 DB\n")['rows'], 'date'));
    }

    public function test_a_file_without_headers_waits_for_the_users_columns(): void
    {
        $csv = "01/06/2026,Kopi,25000,D\n02/06/2026,Teh,10000,D\n";
        $this->assertSame([], $this->read($csv)['rows']);
        $this->assertCount(4, $this->read($csv)['headers']);
        $this->assertCount(2, $this->read($csv, 0, ['date' => 0, 'description' => 1, 'amount' => 2, 'direction' => 3])['rows']);
        $this->assertSame([], $this->read('bukan csv')['rows']);
    }
}
