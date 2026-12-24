<?php

namespace Tests\Feature;

use Tests\TestCase;

class ImportTest extends TestCase
{
    private const CSV = "Tanggal;Keterangan;Debet;Kredit;Saldo\n01/06/2026;Kopi Tuku 0601;25.000;;975.000\n01/06/2026;Kopi Tuku 0601;25.000;;950.000\n"
        ."02/06/2026;Setor dari dompet;;200.000;1.150.000\n03/06/2026;GAJI JUNI;;5.000.000;6.150.000\nTotal;;;;\n";

    private function preview(array $account, string $csv = self::CSV)
    {
        return $this->api('POST', 'finance/import/preview', ['account_id' => $account['id'], 'content' => $csv]);
    }

    private function balance(string $name): int
    {
        return collect($this->api('GET', 'finance/accounts')->json('data'))->firstWhere('name', $name)['balance_minor'];
    }

    public function test_preview_records_nothing_and_import_records_each_line_once(): void
    {
        $bank = $this->account('BCA', 1_000_000);
        $dompet = $this->account('Dompet', 500_000);
        $rows = $this->preview($bank)->assertOk()->assertJsonCount(4, 'data.rows')->assertJsonCount(1, 'data.skipped')->json('data.rows');
        $this->assertDatabaseCount('financial_transactions', 0);
        $this->assertCount(4, array_unique(array_column($rows, 'ref'))); // two identical coffees stay two lines

        $choices = array_map(fn ($r) => ['ref' => $r['ref'], 'category_id' => $r['category_id']], $rows);
        $choices[2] = ['ref' => $rows[2]['ref'], 'transfer_account_id' => $dompet['id']];
        $body = ['account_id' => $bank['id'], 'content' => self::CSV, 'rows' => $choices];
        $this->api('POST', 'finance/import', $body)->assertCreated()->assertJsonPath('data', ['created' => 4, 'already' => 0]);
        $this->api('POST', 'finance/import', $body)->assertCreated()->assertJsonPath('data', ['created' => 0, 'already' => 4]);

        $this->assertSame(6_150_000, $this->balance('BCA')); // the statement's own closing balance
        $this->assertSame(300_000, $this->balance('Dompet'));
        $this->api('GET', 'finance/summary?month=2026-06')->assertJsonPath('data.income_minor', 5_000_000)->assertJsonPath('data.expense_minor', 50_000);
        $this->api('GET', 'timeline')->assertJsonCount(0, 'data');

        // The wallet's own statement shows the same transfer from the other side.
        $this->preview($dompet, "Tanggal;Keterangan;Debet;Kredit\n02/06/2026;Ke BCA;200.000;\n")->assertJsonPath('data.rows.0.status', 'similar')->assertJsonPath('data.rows.0.similar', 'Setor dari dompet');
    }

    public function test_flags_what_is_already_recorded_and_learns_categories(): void
    {
        $bank = $this->account('BCA');
        $hiburan = $this->categoryId('Hiburan');
        $manual = ['type' => 'expense', 'account_id' => $bank['id'], 'amount_minor' => 25_000, 'date' => '2026-06-02', 'description' => 'Ngopi'];
        $this->make('finance/transactions', $manual);
        $this->make('finance/transactions', ['amount_minor' => 9, 'date' => '2026-05-01', 'description' => 'KOPI TUKU 0501', 'category_id' => $hiburan] + $manual);

        $rows = $this->preview($bank)->json('data.rows');
        $this->assertSame(['similar', 'new', 'new', 'new'], array_column($rows, 'status')); // one entry explains one line
        $this->assertSame($hiburan, $rows[1]['category_id']);

        $this->api('POST', 'finance/import', ['account_id' => $bank['id'], 'content' => self::CSV, 'rows' => [['ref' => $rows[1]['ref']]]])->assertCreated();
        $id = $this->api('GET', 'finance/transactions?q=Tuku%200601')->json('data.0.id');
        $this->api('DELETE', "finance/transactions/$id"); // deleted on purpose, so it must not come back unasked
        $this->assertSame('imported', $this->preview($bank)->json('data.rows.1.status'));
    }

    public function test_import_is_validated_and_owned(): void
    {
        $bank = $this->account('BCA');
        $usd = $this->account('Dolar', 0, 'USD');
        $rows = $this->preview($bank)->json('data.rows');
        $send = fn (array $row, array $a = []) => $this->api('POST', 'finance/import', ['account_id' => $bank['id'], 'content' => self::CSV, 'rows' => [$row]] + $a);
        $send(['ref' => str_repeat('0', 40)])->assertUnprocessable();
        $send(['ref' => $rows[0]['ref'], 'transfer_account_id' => $usd['id']])->assertUnprocessable();
        $send(['ref' => $rows[0]['ref'], 'transfer_account_id' => $bank['id']])->assertUnprocessable();
        $send(['ref' => $rows[0]['ref'], 'category_id' => $this->categoryId('Gaji')])->assertUnprocessable();
        // One bad row undoes the whole import.
        $this->api('POST', 'finance/import', ['account_id' => $bank['id'], 'content' => self::CSV, 'rows' => [['ref' => $rows[0]['ref']], ['ref' => str_repeat('0', 40)]]])->assertUnprocessable();
        $this->assertDatabaseCount('financial_transactions', 0);

        $this->actingAs($this->makeUser('sari@example.test'));
        $this->preview($bank)->assertUnprocessable();
        $own = $this->account('Punya Sari');
        $ref = $this->preview($own)->json('data.rows.0.ref');
        $this->api('POST', 'finance/import', ['account_id' => $own['id'], 'content' => self::CSV, 'rows' => [['ref' => $ref, 'transfer_account_id' => $bank['id']]]])->assertUnprocessable();
    }
}
