<?php

namespace App\Modules\Finance;

use App\Modules\Identity\User;
use App\Modules\Timeline\LifeEventOccurred;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceService
{
    /** Accounts with the balance derived from the ledger; balances are never stored, so they cannot drift. */
    public function accounts(User $user, bool $withArchived = true): Collection
    {
        $moves = DB::query()->fromSub(
            DB::table('financial_transactions')->where('user_id', $user->id)->whereNull('deleted_at')
                ->selectRaw("account_id, CASE WHEN type = 'income' THEN amount_minor ELSE -amount_minor END AS delta")
                ->unionAll(DB::table('financial_transactions')->where('user_id', $user->id)->whereNull('deleted_at')
                    ->where('type', 'transfer')->selectRaw('to_account_id, to_amount_minor')), 'm')
            ->groupBy('account_id')->selectRaw('account_id, SUM(delta) AS delta, COUNT(*) AS n')->get()->keyBy('account_id');

        return Account::ownedBy($user)->when(! $withArchived, fn ($q) => $q->whereNull('archived_at'))
            ->orderByRaw('archived_at is not null')->orderBy('created_at')->get()
            ->map(fn (Account $a) => $a->toArray() + [
                'balance_minor' => $a->opening_balance_minor + (int) ($moves[$a->id]->delta ?? 0),
                'transactions_count' => (int) ($moves[$a->id]->n ?? 0),
            ]);
    }

    /** @param bool $announce false keeps bulk imports from flooding the timeline */
    public function save(User $user, ?Transaction $transaction, array $data, bool $announce = true): Transaction
    {
        return DB::transaction(function () use ($user, $transaction, $data, $announce) {
            $isNew = $transaction === null;
            $transaction ??= tap(new Transaction, fn ($t) => $t->user_id = $user->id);
            $transaction->fill($data);
            $this->applyRules($user, $transaction);
            $transaction->save();
            if ($isNew && $announce) {
                LifeEventOccurred::dispatch($transaction, "{$transaction->type}.recorded", $transaction->description, [
                    'amount_minor' => $transaction->amount_minor, 'currency' => $transaction->currency, 'date' => $transaction->date->toDateString(),
                ]);
            }

            return $transaction->refresh()->load(Transaction::WITH);
        });
    }

    /** Applies the transaction rules without recording anything. */
    public function check(User $user, array $data): Transaction
    {
        $transaction = new Transaction($data);
        $this->applyRules($user, $transaction);

        return $transaction;
    }

    private function applyRules(User $user, Transaction $t): void
    {
        $fail = fn (string $field, string $msg) => throw ValidationException::withMessages([$field => $msg]);
        $from = Account::ownedBy($user)->findOrFail($t->account_id);
        if ($from->archived_at && $t->isDirty('account_id')) {
            $fail('account_id', 'Akun ini sudah diarsipkan.');
        }
        $t->currency = $from->currency;

        if ($t->type === 'transfer') {
            $t->category_id = null;
            if (! $t->to_account_id) {
                $fail('to_account_id', 'Pilih akun tujuan.');
            }
            if ($t->to_account_id === $t->account_id) {
                $fail('to_account_id', 'Akun tujuan harus berbeda dari akun asal.');
            }
            $to = Account::ownedBy($user)->findOrFail($t->to_account_id);
            if ($to->archived_at && $t->isDirty('to_account_id')) {
                $fail('to_account_id', 'Akun ini sudah diarsipkan.');
            }
            if ($to->currency === $from->currency) {
                $t->to_amount_minor = $t->amount_minor;
            } elseif (! $t->to_amount_minor) {
                $fail('to_amount_minor', "Isi jumlah yang diterima dalam {$to->currency}.");
            }

            return;
        }
        $t->to_account_id = $t->to_amount_minor = null;
        if ($t->category_id && Category::ownedBy($user)->findOrFail($t->category_id)->kind !== $t->type) {
            $fail('category_id', 'Kategori tidak cocok dengan jenis transaksi.');
        }
    }

    public function month(User $user, ?string $month = null): CarbonImmutable
    {
        return $month ? CarbonImmutable::parse("$month-01") : CarbonImmutable::parse($user->today()->format('Y-m-01'));
    }

    /**
     * Income, expense and net for a date range in one currency. Transfers are excluded: moving
     * your own money between accounts is neither income nor expense.
     */
    public function totals(User $user, string $from, string $to, string $currency): array
    {
        $rows = DB::table('financial_transactions')->where('user_id', $user->id)->whereNull('deleted_at')
            ->where('currency', $currency)->whereIn('type', ['income', 'expense'])->whereBetween('date', [$from, $to])
            ->groupBy('type')->selectRaw('type, SUM(amount_minor) AS total')->pluck('total', 'type');
        $income = (int) ($rows['income'] ?? 0);
        $expense = (int) ($rows['expense'] ?? 0);

        return ['income_minor' => $income, 'expense_minor' => $expense, 'net_minor' => $income - $expense];
    }

    public function byCategory(User $user, string $from, string $to, string $currency, string $type = 'expense'): Collection
    {
        return DB::table('financial_transactions as t')->leftJoin('financial_categories as c', 'c.id', '=', 't.category_id')
            ->where('t.user_id', $user->id)->whereNull('t.deleted_at')->where('t.currency', $currency)->where('t.type', $type)
            ->whereBetween('t.date', [$from, $to])->groupBy('c.id', 'c.name')->orderByDesc('total_minor')
            ->selectRaw("c.id AS category_id, COALESCE(c.name, 'Tanpa kategori') AS name, SUM(t.amount_minor)::bigint AS total_minor")->get();
    }

    public function summary(User $user, ?string $month = null, ?string $currency = null): array
    {
        $currency ??= $user->settings->currency;
        $start = $this->month($user, $month);
        $range = fn (CarbonImmutable $m) => [$m->toDateString(), $m->endOfMonth()->toDateString()];
        $accounts = $this->accounts($user, false)->where('currency', $currency);

        return [
            'month' => $start->format('Y-m'), 'currency' => $currency,
            'total_balance_minor' => $accounts->sum('balance_minor'),
            ...$this->totals($user, ...$range($start), currency: $currency),
            'previous' => $this->totals($user, ...$range($start->subMonth()), currency: $currency),
            'by_category' => $this->byCategory($user, ...$range($start), currency: $currency),
            'trend' => collect(range(5, 0))->map(fn ($i) => ['month' => $start->subMonths($i)->format('Y-m')]
                + $this->totals($user, ...$range($start->subMonths($i)), currency: $currency))->all(),
        ];
    }

    /** Budgets of a month with usage. A budget without category covers all spending. */
    public function budgets(User $user, ?string $month = null): Collection
    {
        $start = $this->month($user, $month);
        $spent = [];

        return Budget::ownedBy($user)->with('category:id,name')->where('month', $start->toDateString())->get()
            ->map(function (Budget $b) use ($user, $start, &$spent) {
                $rows = $spent[$b->currency] ??= $this->byCategory($user, $start->toDateString(), $start->endOfMonth()->toDateString(), $b->currency);
                $used = (int) ($b->category_id ? $rows->firstWhere('category_id', $b->category_id)?->total_minor : $rows->sum('total_minor'));
                $percent = intdiv($used * 100, $b->amount_minor);

                return $b->toArray() + [
                    'used_minor' => $used, 'remaining_minor' => $b->amount_minor - $used, 'percent' => $percent,
                    'level' => match (true) {
                        $used > $b->amount_minor => 'over', $percent >= 80 => 'near', default => 'ok'
                    },
                ];
            })->sortByDesc('percent')->values();
    }
}
