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

    private function edit(string $id, array $base, array $changes, string $at = '2026-06-09T20:00:00+07:00', ?string $key = null): array
    {
        return ['key' => $key ?? (string) Str::uuid(), 'type' => 'task.update', 'payload' => ['id' => $id, 'base' => $base, 'changes' => $changes, 'changed_at' => $at]];
    }

    public function test_offline_task_edits_apply_in_order_once_and_keep_their_time(): void
    {
        $t = $this->make('tasks', ['title' => 'A', 'due_date' => '2026-06-09', 'recurrence' => 'weekly']);
        $ops = [$this->edit($t['id'], ['title' => 'A'], ['title' => 'B']), $this->edit($t['id'], ['title' => 'B', 'status' => 'pending'], ['title' => 'C', 'status' => 'completed'])];
        $this->api('POST', 'sync', ['operations' => $ops])->assertOk()->assertJsonPath('data.0.status', 'done')->assertJsonPath('data.1.status', 'done');
        $this->api('POST', 'sync', ['operations' => $ops])->assertJsonPath('data.0.status', 'duplicate')->assertJsonPath('data.1.status', 'duplicate');

        $this->assertDatabaseHas('tasks', ['id' => $t['id'], 'title' => 'C', 'completed_at' => '2026-06-09 13:00:00+00']);
        $this->assertDatabaseHas('life_events', ['node_id' => $t['id'], 'kind' => 'task.completed', 'occurred_at' => '2026-06-09 13:00:00+00']);
        $this->assertDatabaseCount('tasks', 2); // the recurring successor, created once
    }

    public function test_offline_edits_merge_by_field_and_ask_only_when_both_sides_changed_it(): void
    {
        $t = $this->make('tasks', ['title' => 'A']);
        $this->api('PATCH', "tasks/{$t['id']}", ['title' => 'Dari laptop']);

        $this->api('POST', 'sync', ['operations' => [$this->edit($t['id'], ['priority' => 'medium'], ['priority' => 'high'])]])->assertJsonPath('data.0.status', 'done');
        $clash = $this->edit($t['id'], ['title' => 'A', 'category' => null], ['title' => 'Dari ponsel', 'category' => 'Rumah']);
        $this->api('POST', 'sync', ['operations' => [$clash]])->assertJsonPath('data.0.status', 'conflict')->assertJsonPath('data.0.current.title', 'Dari laptop');
        $this->assertDatabaseHas('tasks', ['id' => $t['id'], 'title' => 'Dari laptop', 'priority' => 'high', 'category' => null]);

        // The same value on both sides is agreement, not a conflict.
        $this->api('POST', 'sync', ['operations' => [$this->edit($t['id'], ['title' => 'A'], ['title' => 'Dari laptop'])]])->assertJsonPath('data.0.status', 'done');
    }

    public function test_offline_task_edits_are_validated_and_owned(): void
    {
        $t = $this->make('tasks', ['title' => 'A']);
        $gone = $this->make('tasks', ['title' => 'X']);
        $this->api('DELETE', "tasks/{$gone['id']}");
        $this->api('POST', 'sync', ['operations' => [
            $this->edit($t['id'], ['title' => 'A'], ['title' => '']), $this->edit($t['id'], [], ['user_id' => 'x']), $this->edit($gone['id'], ['title' => 'X'], ['title' => 'Y']),
            $this->edit($t['id'], ['status' => 'pending'], ['status' => 'completed'], '2030-01-01T00:00:00Z'),
        ]])->assertOk()->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.1.status', 'failed')
            ->assertJsonPath('data.2.error', 'Tugas ini sudah dihapus.')->assertJsonPath('data.3.status', 'done');
        $this->assertDatabaseHas('tasks', ['id' => $t['id'], 'title' => 'A', 'completed_at' => now()]);

        $this->actingAs($this->makeUser('sari@example.test'));
        $this->api('POST', 'sync', ['operations' => [$this->edit($t['id'], ['title' => 'A'], ['title' => 'Dicuri'])]])->assertJsonPath('data.0.status', 'failed')->assertJsonMissing(['current']);
        $this->assertDatabaseHas('tasks', ['id' => $t['id'], 'title' => 'A']);
    }
}
