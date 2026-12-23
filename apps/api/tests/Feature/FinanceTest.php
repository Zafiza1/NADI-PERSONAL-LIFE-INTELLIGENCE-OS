<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    private function tx(array $data, int $status = 201, array $headers = [])
    {
        return $this->api('POST', 'finance/transactions', $data + ['date' => '2026-06-10', 'description' => 'x'], $headers)->assertStatus($status);
    }

    private function balance(string $accountId): int
    {
        return collect($this->api('GET', 'finance/accounts')->json('data'))->firstWhere('id', $accountId)['balance_minor'];
    }

    public function test_income_expense_and_transfer_add_up(): void
    {
        $cash = $this->account('Kas', 100_000);
        $bank = $this->account('Bank');
        $this->tx(['type' => 'income', 'account_id' => $bank['id'], 'amount_minor' => 5_000_000, 'category_id' => $this->categoryId('Gaji')]);
        $lunch = $this->tx(['type' => 'expense', 'account_id' => $cash['id'], 'amount_minor' => 25_000, 'category_id' => $this->categoryId('Makanan')])->json('data');
        $this->tx(['type' => 'transfer', 'account_id' => $bank['id'], 'to_account_id' => $cash['id'], 'amount_minor' => 200_000]);

        $this->assertSame(275_000, $this->balance($cash['id']));
        $this->assertSame(4_800_000, $this->balance($bank['id']));
        $this->api('GET', 'finance/summary')
            ->assertJsonPath('data.income_minor', 5_000_000)->assertJsonPath('data.expense_minor', 25_000)
            ->assertJsonPath('data.net_minor', 4_975_000)->assertJsonPath('data.total_balance_minor', 5_075_000)
            ->assertJsonPath('data.by_category.0.name', 'Makanan')->assertJsonPath('data.by_category.0.total_minor', 25_000)
            ->assertJsonCount(6, 'data.trend');

        $this->api('PATCH', "finance/transactions/{$lunch['id']}", ['amount_minor' => 30_000])->assertOk();
        $this->assertSame(270_000, $this->balance($cash['id']));
        $this->api('DELETE', "finance/transactions/{$lunch['id']}")->assertNoContent();
        $this->assertSame(300_000, $this->balance($cash['id']));
        $this->api('GET', 'finance/summary')->assertJsonPath('data.expense_minor', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'transaction.deleted', 'entity_id' => $lunch['id']]);
    }

    public function test_invalid_transactions_are_refused(): void
    {
        $a = $this->account();
        $this->tx(['type' => 'expense', 'account_id' => $a['id'], 'amount_minor' => 0], 422);
        $this->tx(['type' => 'expense', 'account_id' => $a['id'], 'amount_minor' => 10.5], 422);
        $this->tx(['type' => 'transfer', 'account_id' => $a['id'], 'amount_minor' => 10], 422);
        $this->tx(['type' => 'transfer', 'account_id' => $a['id'], 'to_account_id' => $a['id'], 'amount_minor' => 10], 422);
        $this->tx(['type' => 'income', 'account_id' => $a['id'], 'amount_minor' => 10, 'category_id' => $this->categoryId('Makanan')], 422);
        $this->assertDatabaseCount('financial_transactions', 0);
    }

    public function test_database_refuses_a_malformed_transfer(): void
    {
        $a = $this->account();
        $t = $this->tx(['type' => 'income', 'account_id' => $a['id'], 'amount_minor' => 10])->json('data');
        $this->expectException(QueryException::class);
        DB::table('financial_transactions')->where('id', $t['id'])->update(['type' => 'transfer']);
    }

    public function test_changing_type_clears_fields_that_no_longer_apply(): void
    {
        [$a, $b] = [$this->account('A'), $this->account('B')];
        $t = $this->tx(['type' => 'transfer', 'account_id' => $a['id'], 'to_account_id' => $b['id'], 'amount_minor' => 10])->json('data');
        $this->api('PATCH', "finance/transactions/{$t['id']}", ['type' => 'expense'])->assertOk()->assertJsonPath('data.to_account_id', null);
        $this->assertSame([-10, 0], [$this->balance($a['id']), $this->balance($b['id'])]);
    }

    public function test_currencies_are_never_mixed(): void
    {
        $idr = $this->account('Rupiah', 1_000_000);
        $usd = $this->account('Dolar', 0, 'USD');
        $this->tx(['type' => 'transfer', 'account_id' => $idr['id'], 'to_account_id' => $usd['id'], 'amount_minor' => 160_000], 422);
        $this->tx(['type' => 'transfer', 'account_id' => $idr['id'], 'to_account_id' => $usd['id'], 'amount_minor' => 160_000, 'to_amount_minor' => 1_000]);
        $this->tx(['type' => 'expense', 'account_id' => $usd['id'], 'amount_minor' => 250]);
        $this->assertSame(750, $this->balance($usd['id']));
        $this->api('GET', 'finance/summary')->assertJsonPath('data.total_balance_minor', 840_000)->assertJsonPath('data.expense_minor', 0);
        $this->api('GET', 'finance/summary?currency=USD')->assertJsonPath('data.expense_minor', 250);
    }

    public function test_the_same_idempotency_key_records_money_once(): void
    {
        $a = $this->account();
        $key = (string) Str::uuid();
        $body = ['type' => 'income', 'account_id' => $a['id'], 'amount_minor' => 500];
        $first = $this->tx($body, 201, ['Idempotency-Key' => $key])->json('data.id');
        $this->assertSame($first, $this->tx($body, 201, ['Idempotency-Key' => $key])->json('data.id'));
        $this->tx(['amount_minor' => 900] + $body, 409, ['Idempotency-Key' => $key]);
        $this->assertSame(500, $this->balance($a['id']));
    }

    public function test_budget_usage_and_alerts(): void
    {
        $a = $this->account();
        $food = $this->categoryId('Makanan');
        $this->make('finance/budgets', ['month' => '2026-06', 'category_id' => $food, 'amount_minor' => 100_000]);
        $this->make('finance/budgets', ['month' => '2026-06', 'amount_minor' => 1_000_000]);
        $this->tx(['type' => 'expense', 'account_id' => $a['id'], 'amount_minor' => 85_000, 'category_id' => $food]);
        $this->tx(['type' => 'expense', 'account_id' => $a['id'], 'amount_minor' => 15_000, 'category_id' => $this->categoryId('Belanja')]);
        $this->tx(['type' => 'expense', 'account_id' => $a['id'], 'amount_minor' => 99_000, 'category_id' => $food, 'date' => '2026-05-31']);

        $this->api('GET', 'finance/budgets?month=2026-06')->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.percent', 85)->assertJsonPath('data.0.level', 'near')->assertJsonPath('data.0.remaining_minor', 15_000)
            ->assertJsonPath('data.1.used_minor', 100_000);
        $this->api('GET', 'dashboard')->assertJsonFragment(['text' => 'Anggaran Makanan terpakai 85%.']);

        $this->make('finance/budgets', ['month' => '2026-06', 'category_id' => $food, 'amount_minor' => 50_000]);
        $this->api('GET', 'finance/budgets?month=2026-06')->assertJsonCount(2, 'data')->assertJsonPath('data.0.level', 'over');
    }

    public function test_savings_goal_counts_linked_money(): void
    {
        [$a, $b] = [$this->account('A', 1_000_000), $this->account('Tabungan')];
        $goal = $this->make('goals', ['name' => 'Dana darurat', 'target_amount_minor' => 1_000_000]);
        $this->tx(['type' => 'transfer', 'account_id' => $a['id'], 'to_account_id' => $b['id'], 'amount_minor' => 300_000, 'goal_id' => $goal['id']]);
        $this->tx(['type' => 'expense', 'account_id' => $b['id'], 'amount_minor' => 50_000, 'goal_id' => $goal['id']]);
        $this->api('GET', "goals/{$goal['id']}")->assertJsonPath('data.saved_amount_minor', 250_000)->assertJsonPath('data.progress', 25);
    }

    public function test_account_with_history_can_be_archived_but_not_deleted(): void
    {
        $a = $this->account();
        $this->tx(['type' => 'income', 'account_id' => $a['id'], 'amount_minor' => 1]);
        $this->api('DELETE', "finance/accounts/{$a['id']}")->assertConflict();
        $this->api('PATCH', "finance/accounts/{$a['id']}", ['archived' => true])->assertOk();
        $this->tx(['type' => 'income', 'account_id' => $a['id'], 'amount_minor' => 1], 422);
    }
}
