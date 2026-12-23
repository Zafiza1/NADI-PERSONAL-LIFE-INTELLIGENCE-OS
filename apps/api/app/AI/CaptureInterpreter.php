<?php

namespace App\AI;

use App\AI\Prompts\Prompts;
use App\Modules\Capture\RuleClassifier;
use App\Modules\Capture\TextParser;
use App\Modules\Finance\Category;
use App\Modules\Identity\User;
use App\Modules\Memory\Memory;

/** Asks the model for structure, then checks every field before it becomes a proposal. */
final class CaptureInterpreter
{
    private const SCHEMA = [
        'type' => 'object', 'required' => ['items'],
        'properties' => ['items' => ['type' => 'array', 'items' => [
            'type' => 'object', 'required' => ['kind', 'title'],
            'properties' => [
                'kind' => ['type' => 'string', 'enum' => ['task', 'expense', 'income', 'memory', 'project']],
                'title' => ['type' => 'string'],
                'amount' => ['type' => ['integer', 'null']],
                'category' => ['type' => ['string', 'null']],
                'date' => ['type' => ['string', 'null'], 'description' => 'YYYY-MM-DD'],
                'priority' => ['type' => ['string', 'null'], 'enum' => ['low', 'medium', 'high', 'urgent', null]],
                'memory_type' => ['type' => ['string', 'null'], 'enum' => [...Memory::TYPES, null]],
            ],
        ]]],
    ];

    public function __construct(private AiGateway $gateway, private RuleClassifier $rules) {}

    /** @return list<array{action: string, payload: array, confidence: string, questions: list<string>}> */
    public function interpret(User $user, string $text): array
    {
        $categories = Category::ownedBy($user)->get(['id', 'name', 'kind']);
        $reply = $this->gateway->for($user)->chat([
            ['role' => 'system', 'content' => Prompts::capture($user, $categories->pluck('name')->unique()->implode(', '))],
            ['role' => 'user', 'content' => $text],
        ], schema: self::SCHEMA);

        $items = json_decode($reply->content, true)['items'] ?? null;
        if (! is_array($items) || ! $items) {
            throw new AiUnavailable('AI tidak memberi hasil yang bisa dipakai. Usulan sebelumnya tetap berlaku.');
        }
        $results = array_values(array_filter(array_map(fn ($i) => is_array($i) ? $this->toProposal($user, $text, $i, $categories) : null, array_slice($items, 0, 8))));

        return $results ?: throw new AiUnavailable('AI tidak memberi hasil yang bisa dipakai. Usulan sebelumnya tetap berlaku.');
    }

    private function toProposal(User $user, string $text, array $i, $categories): ?array
    {
        $title = is_string($i['title'] ?? null) ? trim(mb_substr($i['title'], 0, 200)) : '';
        if ($title === '') {
            return null;
        }
        $date = is_string($i['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $i['date']) && strtotime($i['date']) ? $i['date'] : null;
        $questions = [];

        switch ($i['kind'] ?? null) {
            case 'task':
                $priority = in_array($i['priority'] ?? null, ['low', 'medium', 'high', 'urgent'], true) ? $i['priority'] : 'medium';

                return ['action' => 'create_task', 'payload' => ['title' => $title, 'due_date' => $date, 'priority' => $priority], 'confidence' => 'medium', 'questions' => []];
            case 'project':
                return ['action' => 'create_project', 'payload' => ['name' => $title, 'deadline' => $date, 'status' => 'planned'], 'confidence' => 'medium', 'questions' => []];
            case 'expense':
            case 'income':
                $amount = is_int($i['amount'] ?? null) && $i['amount'] > 0 ? $i['amount'] : null;
                // An amount that is not in the user's text was invented: drop it and ask.
                if ($amount === null || ! in_array($amount, TextParser::allAmounts($text), true)) {
                    $amount = null;
                    $questions[] = 'Jumlah tidak ditemukan dalam teks. Isi secara manual.';
                }
                $category = $categories->first(fn ($c) => $c->kind === $i['kind'] && mb_strtolower($c->name) === mb_strtolower((string) ($i['category'] ?? '')))?->id
                    ?? $this->rules->category($user, $text, $i['kind']);
                if (! $category) {
                    $questions[] = 'Kategori belum dikenali.';
                }
                $account = $this->rules->defaultAccount($user);
                if (! $account) {
                    $questions[] = 'Belum ada akun keuangan IDR. Buat akun dulu di Finance.';
                }

                return ['action' => 'create_transaction', 'payload' => [
                    'type' => $i['kind'], 'amount_minor' => $amount, 'description' => $title, 'date' => $date ?? $user->today()->toDateString(),
                    'category_id' => $category, 'account_id' => $account,
                ], 'confidence' => $questions ? 'low' : 'medium', 'questions' => $questions];
            case 'memory':
                $type = in_array($i['memory_type'] ?? null, Memory::TYPES, true) ? $i['memory_type'] : 'note';

                return ['action' => 'create_memory', 'payload' => ['type' => $type, 'title' => $title, 'body' => $title === $text ? null : $text], 'confidence' => 'medium', 'questions' => []];
        }

        return null;
    }
}
