<?php

namespace Tests\Feature;

use App\AI\Agents\Companion;
use App\AI\Tools\ToolRegistry;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->user->settings->update(['ai_provider' => 'ollama']);
    }

    private function say(string $content): array
    {
        return ['message' => ['role' => 'assistant', 'content' => $content]];
    }

    private function use(string $tool, array $args): array
    {
        return ['message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => [['function' => ['name' => $tool, 'arguments' => $args]]]]];
    }

    private function ollama(array ...$replies): void
    {
        Http::fake(['127.0.0.1:11434/*' => Http::sequence($replies)]);
    }

    public function test_answers_with_retrieved_memories_and_names_its_sources(): void
    {
        $m = $this->make('memories', ['title' => 'Resep rendang ibu', 'body' => 'Rahasianya kelapa sangrai']);
        $this->ollama($this->use('search_memories', ['query' => 'rendang']), $this->say('Rahasianya kelapa sangrai.'), $this->say('Sama-sama.'));

        $answer = $this->make('ai/chat', ['content' => 'Apa rahasia rendang ibu?']);
        $this->assertSame('Rahasianya kelapa sangrai.', $answer['content']);
        $this->assertSame($m['id'], $answer['sources'][0]['id']);
        Http::assertSent(fn (Request $r) => str_contains($r['messages'][0]['content'], 'kelapa sangrai'));

        $this->make("ai/conversations/{$answer['conversation_id']}/messages", ['content' => 'Terima kasih']);
        $this->api('GET', "ai/conversations/{$answer['conversation_id']}")->assertJsonCount(4, 'data');
    }

    public function test_a_proposed_task_exists_only_after_approval(): void
    {
        $this->ollama($this->use('create_task_proposal', ['title' => 'Telepon ibu', 'due_date' => '2026-06-11']), $this->say('Saya siapkan usulannya.'));
        $answer = $this->make('ai/chat', ['content' => 'Ingatkan telepon ibu besok']);
        $this->assertDatabaseCount('tasks', 0);
        $this->api('POST', "ai/proposals/{$answer['proposals'][0]['id']}/approve")->assertOk();
        $this->assertDatabaseHas('tasks', ['title' => 'Telepon ibu', 'due_date' => '2026-06-11', 'user_id' => $this->user->id]);
    }

    public function test_the_model_cannot_reach_beyond_its_tools(): void
    {
        $task = $this->make('tasks', ['title' => 'Penting']);
        $tools = app(ToolRegistry::class);
        foreach (['delete_task', 'run_sql', 'approve_proposal', 'update_settings', '__construct', 'definitions'] as $name) {
            $out = $tools->call($this->user, $name, ['id' => $task['id'], 'sql' => 'DROP TABLE tasks']);
            $this->assertArrayHasKey('error', $out['result']);
            $this->assertNull($out['proposal']);
        }
        $this->assertDatabaseHas('tasks', ['title' => 'Penting']);

        // A user_id supplied by the model changes nothing.
        $sari = $this->makeUser('sari@example.test');
        $this->assertSame([], $tools->call($sari, 'list_tasks', ['user_id' => $this->user->id])['result']);
        $this->assertSame([], $tools->call($sari, 'search_memories', ['query' => 'penting'])['result']);
        foreach ($tools->definitions() as $d) {
            $this->assertMatchesRegularExpression('/^(get|list|search)_|_proposal$/', $d['name']);
        }
    }

    public function test_false_claims_of_saved_changes_are_corrected(): void
    {
        $this->ollama($this->use('create_task_proposal', ['title' => 'Telepon bengkel']), $this->say('Siap, biayanya Rp25.000. Tugas Anda telah disetujui.'));
        $content = $this->postJson('/api/v1/ai/chat', ['content' => 'buatkan tugas'])->assertSuccessful()->json('data.content');
        $this->assertStringContainsString('Rp25.000', $content);
        $this->assertStringNotContainsString('telah disetujui', $content);
        $this->assertStringContainsString('belum disimpan', $content);

        $this->assertStringContainsString('tidak mengubah data', Companion::honest('Semua memori telah dihapus.', false));
        $this->assertSame('Ada 2 tugas terbuka.', Companion::honest('Ada 2 tugas terbuka.', false));
    }

    public function test_chat_transactions_use_only_amounts_the_user_wrote(): void
    {
        $tools = app(ToolRegistry::class);
        $amount = fn ($given, string $text) => $tools->call($this->user, 'create_transaction_proposal', ['type' => 'expense', 'amount' => $given, 'description' => 'Bensin'], $text)['proposal']['payload']['amount_minor'];
        $this->assertSame(45000, $amount('45 ribu', 'Catat 45 ribu untuk bensin'));
        $this->assertSame(45000, $amount(45, 'Catat 45 ribu untuk bensin'));
        $this->assertSame(20000, $amount(20000, 'bensin 20rb dan parkir 5rb'));
        $this->assertNull($amount(99000, 'bensin 20rb dan parkir 5rb'));
        $this->assertNull($amount(50000, 'Catat bensin'));
    }

    public function test_a_silent_model_is_asked_again_without_tools(): void
    {
        $this->ollama($this->say(''), $this->say('Saya tidak bisa menghapus memori.'));
        $this->postJson('/api/v1/ai/chat', ['content' => 'Hapus semua memori'])->assertSuccessful()->assertJsonPath('data.content', 'Saya tidak bisa menghapus memori.');
        $this->assertArrayNotHasKey('tools', Http::recorded()->last()[0]->data());
    }

    public function test_endless_tool_calls_are_bounded(): void
    {
        $loop = $this->use('list_tasks', []);
        $this->ollama($loop, $loop, $loop, $this->say('Selesai.'));
        $this->make('ai/chat', ['content' => 'x']);
        Http::assertSentCount(4);
    }

    public function test_unavailable_ai_is_reported_and_leaves_nothing_behind(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);
        $this->api('POST', 'ai/chat', ['content' => 'Halo'])->assertStatus(503)->assertJsonPath('error.code', 'AI_UNAVAILABLE');
        $this->assertDatabaseCount('ai_conversations', 0);
        $this->api('POST', 'ai/briefing')->assertStatus(503);
        $this->api('GET', 'ai/briefing')->assertOk()->assertJsonPath('data.origin', 'rules');
        $this->api('GET', 'dashboard')->assertOk();

        $this->user->settings->update(['ai_provider' => 'off']);
        $this->api('POST', 'ai/chat', ['content' => 'Halo'])->assertStatus(503);
    }

    public function test_ai_capture_cannot_invent_an_amount(): void
    {
        $this->account();
        $capture = $this->make('captures', ['content' => 'makan bakso 20rb dan besok harus bayar kos']);
        $this->ollama($this->say(json_encode(['items' => [
            ['kind' => 'expense', 'title' => 'Bakso', 'amount' => 20000, 'category' => 'Makanan', 'date' => null],
            ['kind' => 'expense', 'title' => 'Kos', 'amount' => 1500000, 'category' => 'Rumah', 'date' => '2026-06-11'],
            ['kind' => 'task', 'title' => 'Bayar kos', 'date' => '2026-06-11', 'priority' => 'nonsense'],
            ['kind' => 'delete_everything', 'title' => 'x'],
        ]])));
        $p = $this->api('POST', "captures/{$capture['id']}/interpret")->assertOk()->json('data.proposals');
        $this->assertCount(3, $p);
        $this->assertSame(20000, $p[0]['payload']['amount_minor']);
        $this->assertNull($p[1]['payload']['amount_minor']);
        $this->assertStringContainsString('Jumlah tidak ditemukan', $p[1]['questions'][0]);
        $this->assertSame('medium', $p[2]['payload']['priority']);
        $this->api('POST', "ai/proposals/{$p[1]['id']}/approve")->assertUnprocessable();
        $this->assertDatabaseCount('financial_transactions', 0);
    }

    public function test_unusable_ai_output_keeps_the_existing_proposal(): void
    {
        $capture = $this->make('captures', ['content' => 'harus lari pagi']);
        $this->ollama($this->say('maaf, saya tidak bisa'));
        $this->api('POST', "captures/{$capture['id']}/interpret")->assertStatus(503);
        $this->assertDatabaseHas('ai_action_proposals', ['id' => $capture['proposals'][0]['id'], 'status' => 'pending']);
    }

    public function test_external_provider_needs_consent_and_configuration(): void
    {
        Http::fake(['ai.example.test/*' => Http::response(['choices' => [['message' => ['content' => 'Halo.']]]])]);
        $this->user->settings->update(['ai_provider' => 'external', 'ai_external_consent' => true]);
        $this->api('POST', 'ai/chat', ['content' => 'Hai'])->assertStatus(503);
        config(['nadi.ai.external' => ['url' => 'https://ai.example.test/v1', 'model' => 'm', 'key' => 'kunci-rahasia']]);
        $this->user->settings->update(['ai_external_consent' => false]);
        $this->api('POST', 'ai/chat', ['content' => 'Hai'])->assertStatus(503);
        Http::assertNothingSent();
        $this->user->settings->update(['ai_external_consent' => true]);
        $this->api('POST', 'ai/chat', ['content' => 'Hai'])->assertCreated();
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer kunci-rahasia'));
        $this->assertStringNotContainsString('kunci-rahasia', $this->api('GET', 'settings')->getContent());
    }
}
