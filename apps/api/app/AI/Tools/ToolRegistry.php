<?php

namespace App\AI\Tools;

use App\Modules\Capture\TextParser;
use App\Modules\Finance\Account;
use App\Modules\Finance\FinanceService;
use App\Modules\Finance\Money;
use App\Modules\Identity\User;
use App\Modules\Intelligence\DashboardService;
use App\Modules\Memory\Memory;
use App\Modules\Memory\MemoryService;
use App\Modules\Projects\ProjectService;
use App\Modules\Tasks\TaskService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Everything the model may do. Reads are scoped to the signed-in user by the same services the
 * API uses; the user is passed by the application, never by the model. Writes do not exist here:
 * a "_proposal" tool only returns a draft for the user to approve.
 */
final class ToolRegistry
{
    public function __construct(
        private DashboardService $dashboard, private TaskService $tasks, private MemoryService $memories,
        private FinanceService $finance, private ProjectService $projects,
    ) {}

    /** @return list<array{name: string, description: string, parameters: array}> */
    public function definitions(): array
    {
        $object = fn (array $props, array $required = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $required];
        $date = ['type' => 'string', 'description' => 'YYYY-MM-DD'];

        return [
            ['name' => 'get_period_review', 'description' => 'Ringkasan tugas selesai, keuangan, dan catatan selama N hari terakhir.', 'parameters' => $object(['days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 31]], ['days'])],
            ['name' => 'list_tasks', 'description' => 'Daftar tugas. scope: open, overdue, today, upcoming.', 'parameters' => $object(['scope' => ['type' => 'string', 'enum' => ['open', 'overdue', 'today', 'upcoming']], 'q' => ['type' => 'string']])],
            ['name' => 'search_memories', 'description' => 'Cari catatan, ide, dan keputusan yang tersimpan.', 'parameters' => $object(['query' => ['type' => 'string']], ['query'])],
            ['name' => 'get_financial_summary', 'description' => 'Pemasukan, pengeluaran, dan kategori pada rentang tanggal.', 'parameters' => $object(['from' => $date, 'to' => $date], ['from', 'to'])],
            ['name' => 'get_project_progress', 'description' => 'Semua proyek beserta kemajuan dan tenggatnya.', 'parameters' => $object([])],
            ['name' => 'create_task_proposal', 'description' => 'Usulkan tugas baru untuk disetujui pengguna.', 'parameters' => $object(['title' => ['type' => 'string'], 'due_date' => $date, 'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'urgent']]], ['title'])],
            ['name' => 'create_transaction_proposal', 'description' => 'Usulkan pencatatan pemasukan atau pengeluaran rupiah untuk disetujui pengguna.', 'parameters' => $object(['type' => ['type' => 'string', 'enum' => ['income', 'expense']], 'amount' => ['type' => 'integer'], 'description' => ['type' => 'string'], 'date' => $date], ['type', 'amount', 'description'])],
        ];
    }

    /**
     * @param  string  $userText  what the user wrote; amounts are checked against it
     * @return array{result: array, sources: list<array>, proposal: ?array}
     */
    public function call(User $user, string $name, array $args, string $userText = ''): array
    {
        try {
            return match ($name) {
                'get_period_review' => $this->read($this->dashboard->review($user, $this->valid($args, ['days' => 'required|integer|between:1,31'])['days'])),
                'list_tasks' => $this->listTasks($user, $this->valid($args, ['scope' => 'nullable|in:open,overdue,today,upcoming', 'q' => 'nullable|string|max:100'])),
                'search_memories' => $this->searchMemories($user, $this->valid($args, ['query' => 'required|string|max:200'])['query']),
                'get_financial_summary' => $this->financialSummary($user, $this->valid($args, ['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from'])),
                'get_project_progress' => $this->projectProgress($user),
                'create_task_proposal' => $this->proposal('create_task', $this->valid($args, ['title' => 'required|string|max:255', 'due_date' => 'nullable|date_format:Y-m-d', 'priority' => 'nullable|in:low,medium,high,urgent']) + ['priority' => 'medium']),
                'create_transaction_proposal' => $this->transactionProposal($user, $this->valid($args, ['type' => 'required|in:income,expense', 'amount' => 'nullable', 'description' => 'required|string|max:255', 'date' => 'nullable|date_format:Y-m-d']), $userText),
                default => $this->read(['error' => "Alat '$name' tidak tersedia."]),
            };
        } catch (ValidationException $e) {
            return $this->read(['error' => 'Argumen tidak valid.', 'details' => $e->errors()]);
        }
    }

    private function valid(array $args, array $rules): array
    {
        return array_filter(Validator::validate($args, $rules), fn ($v) => $v !== null);
    }

    private function read(array $result, array $sources = []): array
    {
        return ['result' => $result, 'sources' => $sources, 'proposal' => null];
    }

    private function proposal(string $action, array $payload, array $questions = []): array
    {
        return [
            'result' => ['status' => 'menunggu persetujuan pengguna', 'usulan' => $payload], 'sources' => [],
            'proposal' => ['action' => $action, 'payload' => $payload, 'confidence' => 'medium', 'questions' => $questions],
        ];
    }

    private function transactionProposal(User $user, array $a, string $userText): array
    {
        // Models garble or invent amounts ("45 ribu" as 45). Only an amount the user wrote is accepted.
        $written = array_values(array_unique(TextParser::allAmounts($userText)));
        $given = is_scalar($a['amount'] ?? null) ? TextParser::amount((string) $a['amount'])['amount'] ?? null : null;
        $amount = in_array($given, $written, true) ? $given : (count($written) === 1 ? $written[0] : null);
        $account = Account::ownedBy($user)->whereNull('archived_at')->where('currency', 'IDR')->oldest()->value('id');

        return $this->proposal('create_transaction', [
            'type' => $a['type'], 'amount_minor' => $amount, 'description' => $a['description'],
            'date' => $a['date'] ?? $user->today()->toDateString(), 'account_id' => $account, 'category_id' => null,
        ], [...($amount === null ? ['Jumlah tidak ditemukan dalam teks. Isi secara manual.'] : []), 'Periksa akun dan kategori.']);
    }

    private function listTasks(User $user, array $a): array
    {
        $tasks = $this->tasks->query($user, $a + ['scope' => 'open'])->limit(30)->get();

        return $this->read($tasks->map(fn ($t) => [
            'title' => $t->title, 'status' => $t->status, 'priority' => $t->priority,
            'due_date' => $t->due_date?->toDateString(), 'project' => $t->project?->name,
        ])->all(), $tasks->take(8)->map(fn ($t) => ['type' => 'task', 'id' => $t->id, 'title' => $t->title])->all());
    }

    /** Matches any word, best match first, so a natural-language question still finds something. */
    public function searchMemories(User $user, string $query, int $limit = 6): array
    {
        $stop = ['yang', 'dan', 'apa', 'saya', 'aku', 'ini', 'itu', 'di', 'ke', 'dari', 'untuk', 'pada', 'saja', 'sudah', 'ada', 'the', 'and', 'what', 'have', 'did', 'my', 'is', 'are', 'about', 'tentang', 'berapa', 'how'];
        $words = array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)), fn ($w) => mb_strlen($w) > 2 && ! in_array($w, $stop));
        $ts = MemoryService::prefixQuery(implode(' ', $words), ' | ');
        $found = $ts === null ? collect() : Memory::ownedBy($user)->whereNull('archived_at')
            ->whereRaw("search @@ to_tsquery('simple', ?)", [$ts])
            ->orderByRaw("ts_rank(search, to_tsquery('simple', ?)) DESC", [$ts])->limit($limit)->get();

        return $this->read($found->map(fn ($m) => [
            'title' => $m->title, 'type' => $m->type, 'created' => $m->created_at->toDateString(), 'body' => (string) str((string) $m->body)->limit(600),
        ])->all(), $found->map(fn ($m) => ['type' => 'memory', 'id' => $m->id, 'title' => $m->title])->all());
    }

    private function financialSummary(User $user, array $a): array
    {
        $c = $user->settings->currency;
        $t = $this->finance->totals($user, $a['from'], $a['to'], $c);

        return $this->read([
            'from' => $a['from'], 'to' => $a['to'], 'pemasukan' => Money::format($t['income_minor'], $c),
            'pengeluaran' => Money::format($t['expense_minor'], $c), 'bersih' => Money::format($t['net_minor'], $c),
            'pengeluaran_per_kategori' => $this->finance->byCategory($user, $a['from'], $a['to'], $c)->map(fn ($r) => [$r->name => Money::format($r->total_minor, $c)])->all(),
        ], [['type' => 'finance', 'id' => null, 'title' => "Transaksi {$a['from']} – {$a['to']}"]]);
    }

    private function projectProgress(User $user): array
    {
        $projects = $this->projects->query($user)->whereIn('status', ['active', 'planned', 'on_hold'])->limit(20)->get();

        return $this->read($projects->map(fn ($p) => [
            'name' => $p->name, 'status' => $p->status, 'progress' => $this->projects->progress($p)['progress'].'%',
            'deadline' => $p->deadline?->toDateString(), 'tugas_selesai' => "$p->tasks_done/$p->tasks_total",
        ])->all(), $projects->take(8)->map(fn ($p) => ['type' => 'project', 'id' => $p->id, 'title' => $p->name])->all());
    }
}
