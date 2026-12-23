<?php

namespace App\Modules\Capture;

use App\Modules\Finance\Account;
use App\Modules\Finance\Category;
use App\Modules\Finance\Transaction;
use App\Modules\Identity\User;

/** Classifies a capture without any AI. Whatever it cannot determine becomes a question, never a guess. */
final class RuleClassifier
{
    private const EXPENSE = 'beli|bayar|belanja|habis|keluar|jajan|makan|ongkos|isi bensin|spent|spend|bought|paid|pay|expense|pengeluaran';

    private const INCOME = 'gaji(?:an)?|terima|menerima|diterima|dapat|dibayar|pemasukan|bonus|honor|received|earned|salary|income|got paid';

    private const TASK = 'harus|perlu|jangan lupa|ingatkan|ingetin|kerjakan|selesaikan|siapkan|kirim|hubungi|telepon|todo|to do|tugas|remind|must|need to|have to|finish|call|deadline';

    private const CATEGORY_WORDS = [
        'Makanan' => 'makan|sarapan|kopi|jajan|nasi|bakso|resto|warung|lunch|dinner|breakfast|coffee|food|snack|minum',
        'Transportasi' => 'bensin|parkir|tol|ojek|gojek|grab|taksi|kereta|bus|tiket|transport|fuel|taxi',
        'Tagihan' => 'listrik|pln|air|pdam|internet|wifi|pulsa|token|tagihan|langganan|bill|subscription',
        'Kesehatan' => 'obat|dokter|apotek|vitamin|klinik|medicine|doctor',
        'Hiburan' => 'nonton|film|bioskop|game|konser|movie|netflix|spotify',
        'Pendidikan' => 'buku|kursus|kuliah|sekolah|book|course',
        'Rumah' => 'kos|kontrakan|sewa|perabot|rent',
        'Belanja' => 'belanja|baju|sepatu|supermarket|indomaret|alfamart|shopping|clothes',
        'Gaji' => 'gaji|gajian|salary', 'Usaha' => 'jualan|klien|client|proyek|project|freelance|honor',
        'Hadiah' => 'hadiah|gift', 'Investasi' => 'dividen|bunga|dividend|interest',
    ];

    /** @return array{action: string, payload: array, confidence: string, questions: list<string>} */
    public function classify(User $user, string $text): array
    {
        $text = trim($text);
        $has = fn (string $pattern) => (bool) preg_match("/\b(?:$pattern)\b/iu", $text);
        $date = TextParser::date($text, $user->today());
        $amount = TextParser::amount($text);

        if (preg_match('/^(?:proyek|project)\s*[:\-]\s*(.+)$/isu', $text, $m)) {
            return $this->result('create_project', ['name' => $this->title($m[1]), 'deadline' => $date['date'] ?? null, 'status' => 'planned'], 'high');
        }
        $income = $has(self::INCOME);
        $expense = $has(self::EXPENSE);
        if ($amount && ($income || $expense || $amount['explicit']) && ! ($has(self::TASK) && ! $income && ! $expense)) {
            return $this->transaction($user, $text, $amount, $date, $income && ! $expense ? 'income' : 'expense', $income || $expense);
        }
        foreach (['decision' => 'memutuskan|keputusan|putuskan|decided|decision', 'idea' => 'ide|idea|gagasan', 'learning' => 'belajar bahwa|pelajaran|learned|catatan belajar',
            'reflection' => 'refleksi|bersyukur|merasa|grateful|i feel'] as $type => $pattern) {
            if ($has($pattern)) {
                return $this->memory($text, $type, 'high');
            }
        }
        if ($has(self::TASK) || ($date && $date['date'] > $user->today()->toDateString())) {
            $clean = preg_replace('/^(?:saya |aku |i )?(?:harus|perlu|jangan lupa|ingatkan(?: saya)?(?: untuk)?|todo|tugas|must|need to|have to|remind me to)\s*:?\s*/iu', '', $this->without($text, $date['text'] ?? null));

            return $this->result('create_task', [
                'title' => $this->title($clean ?: $text), 'due_date' => $date['date'] ?? null,
                'priority' => $has('penting|segera|urgent|asap|important') ? 'high' : 'medium',
            ], $has(self::TASK) ? 'high' : 'medium');
        }

        return $this->memory($text, 'note', 'low');
    }

    private function transaction(User $user, string $text, array $amount, ?array $date, string $type, bool $clear): array
    {
        $categoryId = $this->category($user, $text, $type);
        $account = $this->defaultAccount($user);
        $questions = [];
        if (! $clear) {
            $questions[] = 'Apakah ini benar pengeluaran?';
        }
        if (! $categoryId) {
            $questions[] = 'Kategori belum dikenali.';
        }
        if (! $account) {
            $questions[] = 'Belum ada akun keuangan IDR. Buat akun dulu di Finance.';
        }
        $description = $this->without($text, $amount['text'], $date['text'] ?? null);
        $description = trim(preg_replace('/^(?:i |saya |aku )?(?:spent|paid|bayar|habis|keluar|received|terima|menerima)\s+(?:on |for |untuk |buat )?|\s+(?:seharga|sebesar)$/iu', '', $description));

        return $this->result('create_transaction', [
            'type' => $type, 'amount_minor' => $amount['amount'], 'description' => $this->title($description ?: $text),
            'date' => $date['date'] ?? $user->today()->toDateString(), 'category_id' => $categoryId, 'account_id' => $account,
        ], $clear && $amount['explicit'] && $categoryId ? 'high' : 'medium', $questions);
    }

    public function category(User $user, string $text, string $type): ?string
    {
        $categories = Category::ownedBy($user)->where('kind', $type)->pluck('id', 'name');
        foreach ($categories as $name => $id) { // the user's own category names win
            if ($name !== 'Lainnya' && preg_match('/\b'.preg_quote($name, '/').'\b/iu', $text)) {
                return $id;
            }
        }
        foreach (self::CATEGORY_WORDS as $name => $words) {
            if (isset($categories[$name]) && preg_match("/\b(?:$words)\b/iu", $text)) {
                return $categories[$name];
            }
        }

        return null;
    }

    /** The account used most recently, otherwise the oldest one. The user can change it before approving. */
    public function defaultAccount(User $user): ?string
    {
        $open = Account::ownedBy($user)->whereNull('archived_at')->where('currency', 'IDR');

        return Transaction::ownedBy($user)->whereIn('account_id', (clone $open)->select('id'))->latest()->value('account_id')
            ?? $open->oldest()->value('id');
    }

    private function memory(string $text, string $type, string $confidence): array
    {
        $first = trim(strtok($text, "\n"));

        return $this->result('create_memory', [
            'type' => $type, 'title' => $this->title($first), 'body' => mb_strlen($first) < mb_strlen($text) || mb_strlen($first) > 200 ? $text : null,
        ], $confidence);
    }

    private function without(string $text, ?string ...$parts): string
    {
        foreach (array_filter($parts) as $part) {
            $text = str_replace($part, ' ', $text);
        }
        $text = trim(preg_replace('/\s+/u', ' ', $text), " \t\n,.;:-");

        return preg_replace('/\s+(?:on|at|by|pada|di|untuk)$/iu', '', $text);
    }

    private function title(string $text): string
    {
        return str((string) str(trim(preg_replace('/\s+/u', ' ', $text)))->limit(200))->ucfirst()->toString();
    }

    private function result(string $action, array $payload, string $confidence, array $questions = []): array
    {
        return compact('action', 'payload', 'confidence', 'questions');
    }
}
