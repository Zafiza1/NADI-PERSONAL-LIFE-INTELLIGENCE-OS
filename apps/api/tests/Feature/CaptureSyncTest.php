<?php

namespace Tests\Feature;

use Illuminate\Support\Str;
use Tests\TestCase;

class CaptureSyncTest extends TestCase
{
    public function test_expense_text_becomes_a_proposal_and_only_approval_records_it(): void
    {
        $a = $this->account();
        $capture = $this->make('captures', ['content' => 'I spent Rp25000 on lunch today']);
        $p = $capture['proposals'][0];
        $this->assertSame('create_transaction', $p['action']);
        $this->assertSame('high', $p['confidence']);
        $this->assertSame(['expense', 25000, 'Lunch', '2026-06-10', $this->categoryId('Makanan'), $a['id']],
            [$p['payload']['type'], $p['payload']['amount_minor'], $p['payload']['description'], $p['payload']['date'], $p['payload']['category_id'], $p['payload']['account_id']]);
        $this->assertDatabaseCount('financial_transactions', 0);

        $this->api('POST', "ai/proposals/{$p['id']}/approve")->assertOk();
        $this->api('POST', "ai/proposals/{$p['id']}/approve")->assertConflict();
        $this->assertDatabaseCount('financial_transactions', 1);
        $this->assertDatabaseHas('captures', ['id' => $capture['id'], 'status' => 'processed']);
        $this->api('GET', 'finance/summary')->assertJsonPath('data.expense_minor', 25000);
    }

    public function test_classifies_the_other_kinds(): void
    {
        foreach ([
            ['harus kirim laporan besok', 'create_task', ['title' => 'Kirim laporan', 'due_date' => '2026-06-11']],
            ['Ide: aplikasi resep keluarga', 'create_memory', ['type' => 'idea']],
            ['Memutuskan pindah kerja tahun ini', 'create_memory', ['type' => 'decision']],
            ['Proyek: renovasi dapur', 'create_project', ['name' => 'Renovasi dapur']],
            ['terima gaji 7,5jt', 'create_transaction', ['type' => 'income', 'amount_minor' => 7_500_000]],
            ['wifi kantor: tamu123', 'create_memory', ['type' => 'note']],
        ] as [$text, $action, $expected]) {
            $p = $this->make('captures', ['content' => $text])['proposals'][0];
            $this->assertSame($action, $p['action'], $text);
            foreach ($expected as $k => $v) {
                $this->assertSame($v, $p['payload'][$k], "$text: $k");
            }
        }
    }

    public function test_edited_and_rejected_proposals(): void
    {
        $p = $this->make('captures', ['content' => 'harus beli susu'])['proposals'][0];
        $this->api('POST', "ai/proposals/{$p['id']}/approve", ['payload' => ['title' => '']])->assertUnprocessable();
        $this->api('POST', "ai/proposals/{$p['id']}/approve", ['payload' => ['title' => 'Beli susu 2 liter', 'priority' => 'low']])->assertOk();
        $this->assertDatabaseHas('tasks', ['title' => 'Beli susu 2 liter', 'priority' => 'low']);

        $c = $this->make('captures', ['content' => 'harus lari']);
        $this->api('POST', "ai/proposals/{$c['proposals'][0]['id']}/reject")->assertOk();
        $this->assertDatabaseHas('captures', ['id' => $c['id'], 'status' => 'dismissed']);
        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_offline_operations_sync_without_duplicates(): void
    {
        $op = fn ($text, $key = null) => ['key' => $key ?? (string) Str::uuid(), 'type' => 'capture.create', 'payload' => ['content' => $text, 'source' => 'offline', 'captured_at' => '2026-06-09T22:00:00+07:00']];
        $ops = [$op('catatan satu'), $op(''), $op('catatan dua')];

        $this->api('POST', 'sync', ['operations' => $ops])->assertOk()
            ->assertJsonPath('data.0.status', 'done')->assertJsonPath('data.1.status', 'failed')->assertJsonPath('data.1.retryable', false)->assertJsonPath('data.2.status', 'done');
        $this->api('POST', 'sync', ['operations' => $ops])->assertJsonPath('data.0.status', 'duplicate')->assertJsonPath('data.2.status', 'duplicate');
        $this->assertDatabaseCount('captures', 2);
        $this->assertDatabaseHas('captures', ['content' => 'catatan satu', 'captured_at' => '2026-06-09 15:00:00+00']);

        $this->api('POST', 'sync', ['operations' => [$op('isi lain', $ops[0]['key'])]])->assertJsonPath('data.0.status', 'failed');
        $this->assertDatabaseCount('captures', 2);
    }
}
