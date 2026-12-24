<?php

namespace App\Modules\Finance\Import;

use App\Modules\Capture\RuleClassifier;
use App\Modules\Finance\Account;
use App\Modules\Finance\Category;
use App\Modules\Finance\FinanceService;
use App\Modules\Finance\Transaction;
use App\Modules\Identity\User;
use App\Shared\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ImportService
{
    public const MAX_ROWS = 1000;

    public function __construct(private StatementParser $parser, private FinanceService $finance, private RuleClassifier $classifier) {}

    /** What the file says and what NADI would do with it. Records nothing. */
    public function preview(User $user, Account $account, string $csv, ?array $columns): array
    {
        $read = $this->read($user, $account, $csv, $columns);
        $rows = $read['rows'];
        if (! $rows) {
            return $read;
        }
        $refs = array_column($rows, 'ref');
        $imported = Transaction::withTrashed()->where('user_id', $user->id)->whereIn('import_ref', $refs)->pluck('import_ref')->flip();
        $dates = array_column($rows, 'date');
        $day = fn (string $d, int $n) => CarbonImmutable::parse($d)->addDays($n)->toDateString();
        // Entries already typed in by hand, or the other side of a transfer.
        $existing = Transaction::ownedBy($user)->whereBetween('date', [$day(min($dates), -1), $day(max($dates), 1)])
            ->where(fn ($q) => $q->where('account_id', $account->id)->orWhere('to_account_id', $account->id))
            ->where(fn ($q) => $q->whereNull('import_ref')->orWhereNotIn('import_ref', $refs))->orderBy('date')->get()->all();
        $learned = $this->learnedCategories($user);

        foreach ($rows as &$row) {
            $type = $row['direction'] === 'in' ? 'income' : 'expense';
            $row['category_id'] = $learned[$this->key($type, $row['description'])] ?? $this->classifier->category($user, $row['description'], $type);
            $row['status'] = isset($imported[$row['ref']]) ? 'imported' : 'new';
            $row['similar'] = null;
            if ($row['status'] === 'imported') {
                continue;
            }
            foreach ($existing as $i => $t) {
                $in = $t->type === 'income' || $t->to_account_id === $account->id;
                $amount = $t->to_account_id === $account->id ? $t->to_amount_minor : $t->amount_minor;
                $near = $t->date->toDateString() >= $day($row['date'], -1) && $t->date->toDateString() <= $day($row['date'], 1);
                if ($near && $in === ($row['direction'] === 'in') && $amount === $row['amount_minor']) {
                    $row['status'] = 'similar';
                    $row['similar'] = $t->description;
                    unset($existing[$i]); // one entry explains one line

                    break;
                }
            }
        }

        return ['rows' => $rows] + $read;
    }

    /**
     * Records the lines the user kept. The file is read again here, so amounts and dates always come from the statement.
     *
     * @param  list<array{ref: string, category_id?: ?string, transfer_account_id?: ?string}>  $choices
     * @return array{created: int, already: int}
     */
    public function import(User $user, Account $account, string $csv, ?array $columns, array $choices): array
    {
        $rows = array_column($this->read($user, $account, $csv, $columns)['rows'], null, 'ref');
        $categories = Category::ownedBy($user)->pluck('kind', 'id');
        $accounts = Account::ownedBy($user)->get()->keyBy('id');

        return DB::transaction(function () use ($user, $account, $choices, $rows, $categories, $accounts) {
            Account::whereKey($account->id)->lockForUpdate()->first(); // two imports at once take turns
            $done = Transaction::withTrashed()->where('user_id', $user->id)->whereIn('import_ref', array_column($choices, 'ref'))->pluck('import_ref')->flip();
            $created = 0;
            foreach ($choices as $i => $choice) {
                $fail = fn (string $message) => throw ValidationException::withMessages(["rows.$i" => $message]);
                $row = $rows[$choice['ref']] ?? $fail('Baris ini tidak ada di file. Baca ulang filenya.');
                if (isset($done[$choice['ref']])) {
                    continue;
                }
                $in = $row['direction'] === 'in';
                $data = ['date' => $row['date'], 'amount_minor' => $row['amount_minor'], 'description' => $row['description'], 'account_id' => $account->id];
                if ($other = $choice['transfer_account_id'] ?? null) {
                    if (($accounts[$other] ?? $fail('Akun transfer tidak ditemukan.'))->currency !== $account->currency) {
                        $fail('Transfer antar mata uang harus dicatat manual.');
                    }
                    $data = ['type' => 'transfer', 'account_id' => $in ? $other : $account->id, 'to_account_id' => $in ? $account->id : $other] + $data;
                } else {
                    $data += ['type' => $in ? 'income' : 'expense', 'category_id' => $choice['category_id'] ?? null];
                    if ($data['category_id'] && ! isset($categories[$data['category_id']])) {
                        $fail('Kategori tidak ditemukan.');
                    }
                }
                $this->finance->save($user, null, $data + ['import_ref' => $choice['ref']], announce: false);
                $created++;
            }
            Audit::log($user->id, 'transactions.imported', 'account', $account->id, ['created' => $created]);

            return ['created' => $created, 'already' => count($choices) - $created];
        });
    }

    private function read(User $user, Account $account, string $csv, ?array $columns): array
    {
        $read = $this->parser->parse($csv, config("money.exponents.$account->currency"), $user->today(), $columns);
        if (count($read['rows']) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['content' => 'Paling banyak '.self::MAX_ROWS.' transaksi sekali impor. Pecah filenya per bulan.']);
        }
        $seen = [];
        foreach ($read['rows'] as &$row) {
            // Two identical coffees on one day are two lines, told apart by their count.
            $line = implode('|', [$account->id, $row['date'], $row['direction'], $row['amount_minor'], mb_strtolower($row['description'])]);
            $row['ref'] = sha1($line.'|'.($seen[$line] = ($seen[$line] ?? 0) + 1));
        }

        return $read;
    }

    /** The category last given to the same description, ignoring numbers such as dates and references. */
    private function learnedCategories(User $user): array
    {
        return Transaction::ownedBy($user)->whereNotNull('category_id')->orderByDesc('date')->limit(1000)->get(['type', 'description', 'category_id'])
            ->reverse()->mapWithKeys(fn ($t) => [$this->key($t->type, $t->description) => $t->category_id])->all();
    }

    private function key(string $type, string $description): string
    {
        return $type.':'.mb_strtolower(trim(preg_replace('/[^\pL]+/u', ' ', $description)));
    }
}
