<?php

namespace App\Modules\Finance;

use App\Modules\Synchronization\Idempotency;
use App\Shared\ApiController;
use App\Shared\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FinanceController extends ApiController
{
    public function __construct(private FinanceService $finance) {}

    public function summary(Request $request)
    {
        $f = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'currency' => ['nullable', $this->currencyRule()]]);

        return $this->ok($this->finance->summary($this->user(), $f['month'] ?? null, $f['currency'] ?? null));
    }

    // Accounts

    public function accounts()
    {
        return $this->ok($this->finance->accounts($this->user()));
    }

    public function storeAccount(Request $request)
    {
        $account = Account::createFor($this->user(), $request->validate($this->accountRules()) + ['currency' => $this->user()->settings->currency]);

        return $this->created($this->finance->accounts($this->user())->firstWhere('id', $account->id));
    }

    public function updateAccount(Request $request, Account $account)
    {
        $data = $request->validate(['archived' => ['sometimes', 'boolean']] + array_map(fn ($r) => ['sometimes', ...$r], $this->accountRules($account->id)));
        $hasHistory = $this->hasHistory($account);
        if ($hasHistory && isset($data['currency']) && $data['currency'] !== $account->currency) {
            throw ValidationException::withMessages(['currency' => 'Mata uang tidak bisa diubah setelah ada transaksi.']);
        }
        if (array_key_exists('archived', $data)) {
            $data['archived_at'] = $data['archived'] ? now() : null;
            unset($data['archived']);
        }
        $account->update($data);

        return $this->ok($this->finance->accounts($this->user())->firstWhere('id', $account->id));
    }

    public function destroyAccount(Account $account)
    {
        abort_if($this->hasHistory($account), 409, 'Akun ini punya transaksi. Arsipkan saja agar riwayatnya tetap utuh.');
        abort_if(RecurringTransaction::ownedBy($this->user())->where(fn ($q) => $q->where('account_id', $account->id)->orWhere('to_account_id', $account->id))->exists(),
            409, 'Akun ini dipakai transaksi rutin. Ubah atau hapus jadwalnya dulu.');
        $account->delete();

        return $this->noContent();
    }

    private function hasHistory(Account $account): bool
    {
        return Transaction::withTrashed()->where('user_id', $account->user_id)
            ->where(fn ($q) => $q->where('account_id', $account->id)->orWhere('to_account_id', $account->id))->exists();
    }

    private function accountRules(?string $ignore = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('financial_accounts')->where('user_id', $this->user()->id)->ignore($ignore)],
            'type' => ['required', Rule::in(['cash', 'bank', 'ewallet', 'custom'])],
            'currency' => [$this->currencyRule()],
            'opening_balance_minor' => ['integer', 'between:-9000000000000,9000000000000'],
        ];
    }

    private function currencyRule()
    {
        return Rule::in(array_keys(config('money.exponents')));
    }

    // Categories

    public function categories()
    {
        return $this->ok(Category::ownedBy($this->user())->orderBy('kind')->orderBy('name')->get());
    }

    public function storeCategory(Request $request)
    {
        $kind = $request->input('kind');

        return $this->created(Category::createFor($this->user(), $request->validate([
            'kind' => ['required', Rule::in(['income', 'expense'])],
            'name' => ['required', 'string', 'max:80', Rule::unique('financial_categories')->where('user_id', $this->user()->id)->where('kind', is_string($kind) ? $kind : '')],
        ])));
    }

    public function destroyCategory(Category $category)
    {
        $category->delete();

        return $this->noContent();
    }

    // Transactions

    public function transactions(Request $request)
    {
        $f = $request->validate([
            'type' => ['nullable', Rule::in(['income', 'expense', 'transfer'])],
            'account_id' => ['nullable', 'uuid'], 'category_id' => ['nullable', 'uuid'], 'goal_id' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'q' => ['nullable', 'string', 'max:100'], 'sort' => ['nullable', Rule::in(['date', 'amount'])],
        ]);

        return $this->page(Transaction::ownedBy($this->user())->with(Transaction::WITH)
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['account_id'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('account_id', $v)->orWhere('to_account_id', $v)))
            ->when($f['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))
            ->when($f['goal_id'] ?? null, fn ($q, $v) => $q->where('goal_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('date', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('date', '<=', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where('description', 'ilike', '%'.addcslashes($v, '%_\\').'%'))
            ->when(($f['sort'] ?? 'date') === 'amount', fn ($q) => $q->orderByDesc('amount_minor'))
            ->orderByDesc('date')->orderByDesc('created_at')->paginate($this->perPage($request)));
    }

    /** An Idempotency-Key header makes retries safe: the same key never records the money twice. */
    public function storeTransaction(TransactionRequest $request, Idempotency $idempotency)
    {
        $data = $request->validated();
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! Str::isUuid($key), 422, 'Idempotency-Key harus berupa UUID.');
        $save = fn () => $this->finance->save($this->user(), null, $data)->toArray();

        return $this->created($key ? $idempotency->run($this->user(), $key, 'transaction.create', $data, $save)['result'] : $save());
    }

    public function showTransaction(Transaction $transaction)
    {
        return $this->ok($transaction->load(Transaction::WITH));
    }

    public function updateTransaction(TransactionRequest $request, Transaction $transaction)
    {
        $before = $transaction->only(['type', 'amount_minor', 'account_id', 'to_account_id', 'date']);
        $saved = $this->finance->save($this->user(), $transaction, $request->validated());
        Audit::log($this->user()->id, 'transaction.updated', 'transaction', $transaction->id, ['before' => $before]);

        return $this->ok($saved);
    }

    public function destroyTransaction(Transaction $transaction)
    {
        $transaction->delete();
        Audit::log($this->user()->id, 'transaction.deleted', 'transaction', $transaction->id);

        return $this->noContent();
    }

    // Budgets

    public function budgets(Request $request)
    {
        $f = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return $this->ok($this->finance->budgets($this->user(), $f['month'] ?? null));
    }

    /** Sets the budget for a month and category, replacing an existing one. */
    public function storeBudget(Request $request)
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'category_id' => ['nullable', 'uuid', Rule::exists('financial_categories', 'id')->where('user_id', $this->user()->id)->where('kind', 'expense')],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:9000000000000'],
        ]);
        $key = ['month' => $data['month'].'-01', 'category_id' => $data['category_id'] ?? null, 'currency' => $this->user()->settings->currency];
        $budget = Budget::ownedBy($this->user())->where($key)->first();
        $budget ? $budget->update(['amount_minor' => $data['amount_minor']]) : $budget = Budget::createFor($this->user(), $key + ['amount_minor' => $data['amount_minor']]);

        return $this->created($this->finance->budgets($this->user(), $data['month'])->firstWhere('id', $budget->id));
    }

    public function destroyBudget(Budget $budget)
    {
        $budget->delete();

        return $this->noContent();
    }
}
