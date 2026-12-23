<?php

namespace App\AI\Agents;

use App\AI\AiGateway;
use App\AI\AiUnavailable;
use App\AI\Prompts\Prompts;
use App\AI\Tools\ToolRegistry;
use App\Modules\Capture\TextParser;
use App\Modules\Finance\Money;
use App\Modules\Identity\User;
use App\Modules\Intelligence\Conversation;
use App\Modules\Intelligence\DashboardService;
use App\Modules\Intelligence\Message;
use App\Modules\Intelligence\Proposal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class Companion
{
    private const MAX_ROUNDS = 4;

    private const HISTORY = 12;

    public function __construct(private AiGateway $gateway, private ToolRegistry $tools, private DashboardService $dashboard) {}

    public function reply(User $user, ?Conversation $conversation, string $question): Message
    {
        $provider = $this->gateway->for($user);
        $memories = $this->tools->searchMemories($user, $question);
        $context = json_encode(['hari_ini' => $this->facts($user), 'memori_terkait' => $memories['result']], JSON_UNESCAPED_UNICODE);
        $sources = $memories['sources'];
        $drafts = [];

        $history = $conversation ? $conversation->messages()->reorder()->latest()->latest('id')->limit(self::HISTORY)->get()->reverse()
            ->map(fn ($m) => ['role' => $m->role, 'content' => $m->content])->values()->all() : [];
        $messages = [['role' => 'system', 'content' => Prompts::companion($user, $context)], ...$history, ['role' => 'user', 'content' => $question]];

        // This question first; earlier ones only when it names no amount ("catat bensin", "45rb").
        $userText = TextParser::allAmounts($question) ? $question : implode("\n", array_column(array_filter($messages, fn ($m) => $m['role'] === 'user'), 'content'));

        for ($round = 1; ; $round++) {
            // The last round offers no tools, which forces an answer and bounds the loop.
            $reply = $provider->chat($messages, $round < self::MAX_ROUNDS ? $this->tools->definitions() : []);
            if (! $reply->toolCalls || $round === self::MAX_ROUNDS) {
                break;
            }
            $calls = array_slice($reply->toolCalls, 0, 5);
            $messages[] = ['role' => 'assistant', 'content' => $reply->content, 'tool_calls' => $calls];
            foreach ($calls as $call) {
                $out = $this->tools->call($user, $call['name'], $call['arguments'], $userText);
                array_push($sources, ...$out['sources']);
                if ($out['proposal'] && ! in_array($out['proposal'], $drafts)) {
                    $drafts[] = $out['proposal'];
                }
                $messages[] = ['role' => 'tool', 'content' => json_encode($out['result'], JSON_UNESCAPED_UNICODE), 'tool_call_id' => $call['id'], 'tool_name' => $call['name']];
            }
        }
        if ($reply->content === '' && ! $drafts) {
            // Small local models sometimes fall silent when offered tools; without them they answer.
            $reply = $provider->chat($messages);
        }
        if ($reply->content === '' && ! $drafts) {
            throw new AiUnavailable('AI tidak memberi jawaban. Coba lagi.');
        }

        // Stored only once an answer exists, so a failed call leaves no half conversation behind.
        return DB::transaction(function () use ($user, $conversation, $question, $reply, $sources, $drafts, $provider) {
            $conversation ??= Conversation::createFor($user, ['title' => (string) str($question)->limit(80)]);
            $conversation->touch();
            Message::createFor($user, ['conversation_id' => $conversation->id, 'role' => 'user', 'content' => $question]);
            $answer = Message::createFor($user, [
                'conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => self::honest($reply->content, (bool) $drafts),
                'sources' => collect($sources)->unique(fn ($s) => $s['type'].$s['id'].$s['title'])->values()->all(), 'provider' => $provider->model(),
            ]);
            foreach ($drafts as $draft) {
                Proposal::createFor($user, $draft + ['message_id' => $answer->id, 'origin' => 'ai']);
            }

            return $answer;
        });
    }

    /** The model never changes data, but may claim it did. The application knows better and corrects it. */
    public static function honest(string $text, bool $hasProposals): string
    {
        $claim = '/\b(telah|sudah|berhasil)\b.*\b(disetujui|disimpan|tersimpan|dibuat|dibuatkan|ditambahkan|dicatat|dihapus|diubah|diperbarui|dijadwalkan|menyimpan|membuat|menambahkan|mencatat|menghapus|mengubah)\b/isu';
        if ($hasProposals) {
            $kept = array_filter(preg_split('/(?<=[.!?])(?=\s)/u', $text), fn ($s) => ! preg_match($claim, $s));

            return trim(trim(implode('', $kept))."\n\nUsulan di bawah belum disimpan. Anda yang memutuskan.");
        }

        return preg_match($claim, $text) ? $text."\n\nCatatan NADI: jawaban ini tidak mengubah data apa pun." : $text;
    }

    /** Always answers: the AI version when generated today, otherwise the same facts as plain sentences. */
    public function briefing(User $user, bool $generate): array
    {
        $key = "briefing:$user->id:".$user->today()->toDateString();
        $facts = $this->facts($user);
        if ($generate) {
            $reply = $this->gateway->for($user)->chat([['role' => 'user', 'content' => Prompts::briefing(json_encode($facts, JSON_UNESCAPED_UNICODE))]]);
            if ($reply->content !== '') {
                // Personal text at rest: encrypted, and gone after the day ends.
                Cache::put($key, encrypt(['text' => $reply->content, 'generated_at' => now()->toIso8601String()]), $user->today()->addDay());
            }
        }
        $stored = Cache::get($key);

        return $stored ? ['origin' => 'ai'] + decrypt($stored) : ['origin' => 'rules', 'text' => $this->plainBriefing($facts), 'generated_at' => null];
    }

    /** Compact, readable facts: small enough for local models. */
    private function facts(User $user): array
    {
        $d = $this->dashboard->today($user);
        $tz = $user->settings->timezone;
        $money = fn (int $v) => Money::format($v, $d['finance']['currency']);
        $task = fn ($t) => ['judul' => $t->title, 'tenggat' => $t->due_date?->toDateString(), 'prioritas' => $t->priority];

        return [
            'tanggal' => $d['date'],
            'prioritas' => $d['priorities']->map($task)->all(), 'tugas_7_hari' => $d['upcoming']->map($task)->all(),
            'jumlah_terlambat' => $d['counts']['overdue'], 'jumlah_tugas_terbuka' => $d['counts']['open'],
            'jadwal' => $d['schedule']->map(fn ($e) => $e->starts_at->tz($tz)->format('H:i').'-'.$e->ends_at->tz($tz)->format('H:i').' '.$e->title)->all(),
            'bentrok' => count($d['conflicts']), 'beban_hari_ini' => $d['workload']['percent'].'% kapasitas',
            'proyek_aktif' => $d['projects']->map(fn ($p) => ['nama' => $p['name'], 'kemajuan' => $p['progress'].'%', 'tenggat' => $p['deadline']])->all(),
            'tujuan' => $d['goals']->map(fn ($g) => ['nama' => $g['name'], 'kemajuan' => $g['progress'].'%'])->all(),
            'keuangan_bulan_ini' => ['saldo' => $money($d['finance']['total_balance_minor']), 'pemasukan' => $money($d['finance']['income_minor']), 'pengeluaran' => $money($d['finance']['expense_minor'])],
            'transaksi_rutin_7_hari' => $d['recurring']->map(fn ($p) => ['nama' => $p->description, 'jenis' => $p->type, 'jumlah' => Money::format($p->amount_minor, $p->currency), 'jatuh_tempo' => $p->next_date->toDateString()])->all(),
            'kebiasaan_belum' => $d['habits']->where('done_today', false)->pluck('name')->all(),
        ];
    }

    private function plainBriefing(array $f): string
    {
        $s = [];
        if ($f['prioritas']) {
            $rest = count($f['prioritas']) - 1;
            $s[] = 'Fokus utama: '.$f['prioritas'][0]['judul'].($rest ? ", lalu $rest prioritas lain." : '.');
        } else {
            $s[] = $f['jumlah_tugas_terbuka'] ? 'Tidak ada tugas mendesak hari ini.' : 'Belum ada tugas terbuka.';
        }
        if ($f['jumlah_terlambat']) {
            $s[] = "{$f['jumlah_terlambat']} tugas melewati tenggat.";
        }
        $s[] = $f['jadwal'] ? count($f['jadwal']).' acara di jadwal, mulai '.$f['jadwal'][0].'.' : 'Jadwal hari ini kosong.';
        if ($f['bentrok']) {
            $s[] = "Ada {$f['bentrok']} jadwal yang bentrok.";
        }
        if ($f['kebiasaan_belum']) {
            $s[] = count($f['kebiasaan_belum']).' kebiasaan menunggu diselesaikan.';
        }

        return implode(' ', $s);
    }
}
