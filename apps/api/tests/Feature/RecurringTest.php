<?php

namespace Tests\Feature;

use App\Shared\Recurrence;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class RecurringTest extends TestCase
{
    public function test_month_ends_do_not_drift(): void
    {
        $next = fn ($from, $rule, $day, $floor = null) => Recurrence::next(CarbonImmutable::parse($from), $rule, $day, $floor ? CarbonImmutable::parse($floor) : null);
        $this->assertSame('2027-02-28', $next('2027-01-31', 'monthly', 31));
        $this->assertSame('2027-03-31', $next('2027-02-28', 'monthly', 31));
        $this->assertSame('2029-02-28', $next('2028-02-29', 'yearly', 29));
        $this->assertSame('2032-02-29', $next('2031-02-28', 'yearly', 29));
        $this->assertSame('2026-06-10', $next('2026-06-01', 'daily', 1, '2026-06-10'));
        $this->assertSame('2026-06-15', $next('2026-06-08', 'weekly', 8, '2026-06-10'));
    }

    public function test_completing_a_recurring_task_creates_the_next_one_once(): void
    {
        $task = $this->make('tasks', ['title' => 'Bayar kos', 'start_date' => '2026-06-08', 'due_date' => '2026-06-10', 'recurrence' => 'monthly', 'priority' => 'high']);
        $open = fn () => $this->api('GET', 'tasks?scope=open')->json('data');

        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'completed'])->assertOk()->assertJsonPath('data.next.due_date', '2026-07-10');
        $this->assertCount(1, $open());
        $this->assertEquals(['title' => 'Bayar kos', 'start_date' => '2026-07-08', 'due_date' => '2026-07-10', 'recurrence' => 'monthly', 'priority' => 'high'],
            array_intersect_key($open()[0], array_flip(['title', 'start_date', 'due_date', 'recurrence', 'priority'])));

        // Unchecking takes the untouched successor back, so toggling never piles up copies.
        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'pending'])->assertOk()->assertJsonPath('data.next', null);
        $this->assertSame([$task['id']], array_column($open(), 'id'));
        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'completed'])->assertOk();

        // One the user already changed is theirs: it stays, and no second copy appears.
        $next = $open()[0];
        $this->api('PATCH', "tasks/{$next['id']}", ['title' => 'Bayar kos baru'])->assertOk();
        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'pending'])->assertOk();
        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'completed'])->assertOk();
        $this->assertSame(['Bayar kos baru'], array_column($open(), 'title'));
    }

    public function test_recurring_tasks_need_a_due_date_and_plain_tasks_do_not_repeat(): void
    {
        $this->api('POST', 'tasks', ['title' => 'x', 'recurrence' => 'daily'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['due_date']]]);
        $this->api('POST', 'tasks', ['title' => 'x', 'recurrence' => 'hourly', 'due_date' => '2026-06-10'])->assertStatus(422);
        $plain = $this->make('tasks', ['title' => 'Sekali', 'due_date' => '2026-06-10']);
        $this->api('PATCH', "tasks/{$plain['id']}", ['status' => 'completed'])->assertOk();
        $this->api('GET', 'tasks?scope=open')->assertJsonCount(0, 'data');
    }

    public function test_a_recurring_transaction_moves_money_only_when_recorded(): void
    {
        $kas = $this->account('Kas', 1_000_000);
        $plan = $this->make('finance/recurring', ['type' => 'expense', 'account_id' => $kas['id'], 'amount_minor' => 350_000, 'description' => 'Internet', 'frequency' => 'monthly', 'next_date' => '2026-05-31', 'category_id' => $this->categoryId('Tagihan')]);
        $balance = fn () => $this->api('GET', 'finance/accounts')->json('data.0.balance_minor');
        $this->assertSame(1_000_000, $balance());
        $this->assertContains('Internet belum dicatat sejak 31 Mei.', array_column($this->api('GET', 'dashboard')->json('data.recommendations'), 'text'));

        $this->api('POST', "finance/recurring/{$plan['id']}/record", ['due_date' => '2026-05-31', 'amount_minor' => 360_000])->assertCreated()
            ->assertJsonPath('data.date', '2026-05-31')->assertJsonPath('data.category.name', 'Tagihan');
        $this->assertSame(640_000, $balance());
        // The same occurrence cannot be recorded twice.
        $this->api('POST', "finance/recurring/{$plan['id']}/record", ['due_date' => '2026-05-31'])->assertStatus(409);
        $this->assertSame(640_000, $balance());

        $this->api('GET', 'finance/recurring')->assertJsonPath('data.0.next_date', '2026-06-30')->assertJsonPath('data.0.amount_minor', 350_000);
        $this->api('POST', "finance/recurring/{$plan['id']}/skip", ['due_date' => '2026-06-30'])->assertOk()->assertJsonPath('data.next_date', '2026-07-31');
        $this->assertSame(640_000, $balance());
        $this->api('DELETE', "finance/recurring/{$plan['id']}")->assertNoContent();
        $this->api('GET', 'finance/transactions')->assertJsonCount(1, 'data');
    }

    public function test_plans_follow_the_transaction_rules_and_ownership(): void
    {
        $kas = $this->account();
        $base = ['type' => 'expense', 'account_id' => $kas['id'], 'amount_minor' => 5, 'description' => 'x', 'frequency' => 'monthly', 'next_date' => '2026-06-20'];
        $this->api('POST', 'finance/recurring', ['category_id' => $this->categoryId('Gaji')] + $base)->assertStatus(422);
        $this->api('POST', 'finance/recurring', ['type' => 'transfer'] + $base)->assertStatus(422);
        $plan = $this->make('finance/recurring', $base);
        $this->actingAs($this->makeUser('sari@example.test'));
        foreach (['record', 'skip'] as $action) {
            $this->api('POST', "finance/recurring/{$plan['id']}/$action", ['due_date' => '2026-06-20'])->assertNotFound();
        }
        $this->api('POST', 'finance/recurring', $base)->assertStatus(422);
    }
}
