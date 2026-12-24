<?php

namespace Tests\Feature;

use App\Shared\Recurrence;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class RecurrenceTest extends TestCase
{
    public function test_dates_keep_their_anchor_day(): void
    {
        $next = fn ($d, $f, $day) => Recurrence::next(CarbonImmutable::parse($d), $f, $day)->toDateString();
        $this->assertSame('2026-02-28', $next('2026-01-31', 'monthly', 31));
        $this->assertSame('2026-03-31', $next('2026-02-28', 'monthly', 31));
        $this->assertSame('2027-01-15', $next('2026-12-15', 'monthly', 15));
        $this->assertSame('2025-02-28', $next('2024-02-29', 'yearly', 29));
        $this->assertSame('2028-02-29', $next('2027-02-28', 'yearly', 29));
        $this->assertSame('2026-06-15', $next('2026-06-12', 'weekdays', 12));
        $this->assertSame('2026-06-19', $next('2026-06-12', 'weekly', 12));
    }

    private function open(): array
    {
        return $this->api('GET', 'tasks?scope=open')->json('data');
    }

    public function test_completing_a_repeating_task_creates_the_next_one_once(): void
    {
        $task = $this->make('tasks', ['title' => 'Laporan', 'start_date' => '2026-06-08', 'due_date' => '2026-06-10', 'recurrence' => 'weekly', 'priority' => 'high']);
        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'completed'])->assertOk()->assertJsonPath('data.recurrence', null);

        $open = $this->open();
        $this->assertCount(1, $open);
        $this->assertSame(['Laporan', '2026-06-15', '2026-06-17', 'weekly', 'high', 1],
            [$open[0]['title'], $open[0]['start_date'], $open[0]['due_date'], $open[0]['recurrence'], $open[0]['priority'], $open[0]['version']]);

        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'completed'])->assertOk();
        $this->assertCount(1, $this->open());
    }

    public function test_undoing_a_completion_takes_the_next_task_back(): void
    {
        $task = $this->make('tasks', ['title' => 'Laporan', 'due_date' => '2026-06-10', 'recurrence' => 'daily']);
        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'completed']);
        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'pending'])->assertJsonPath('data.recurrence', 'daily');
        $this->assertSame([$task['id']], array_column($this->open(), 'id'));

        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'completed']);
        $next = $this->open()[0]['id'];
        $this->api('PATCH', "tasks/$next", ['description' => 'Sudah kusiapkan'])->assertOk();
        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'pending'])->assertJsonPath('data.recurrence', null);
        $this->assertCount(2, $this->open());
    }

    public function test_an_overdue_series_resumes_today_and_needs_a_due_date(): void
    {
        $task = $this->make('tasks', ['title' => 'Minum obat', 'due_date' => '2026-06-01', 'recurrence' => 'daily']);
        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'completed']);
        $this->assertSame('2026-06-10', $this->open()[0]['due_date']);

        $this->api('POST', 'tasks', ['title' => 'x', 'recurrence' => 'daily'])->assertJsonValidationErrorFor('due_date', 'error.details');
        $this->api('PATCH', 'tasks/'.$this->open()[0]['id'], ['due_date' => null])->assertUnprocessable();
    }

    public function test_a_schedule_moves_money_only_when_recorded(): void
    {
        $a = $this->account('Kas', 1_000_000);
        $balance = fn () => $this->api('GET', 'finance/accounts')->json('data.0.balance_minor');
        $r = $this->make('finance/recurring', ['type' => 'expense', 'account_id' => $a['id'], 'amount_minor' => 300_000, 'description' => 'Internet',
            'category_id' => $this->categoryId('Tagihan'), 'frequency' => 'monthly', 'next_date' => '2026-05-31']);
        $this->assertSame(1_000_000, $balance());
        $this->api('GET', 'dashboard')->assertJsonPath('data.finance.recurring.0.due', true);

        $body = ['occurrence' => '2026-05-31', 'date' => '2026-06-10', 'amount_minor' => 310_000];
        $this->api('POST', "finance/recurring/{$r['id']}/record", $body)->assertCreated()
            ->assertJsonPath('data.date', '2026-06-10')->assertJsonPath('data.category.name', 'Tagihan');
        $this->assertSame(690_000, $balance());

        // The same request again must not pay twice.
        $this->api('POST', "finance/recurring/{$r['id']}/record", $body)->assertConflict();
        $this->assertSame(690_000, $balance());
        $this->api('GET', 'finance/recurring')->assertJsonPath('data.0.next_date', '2026-06-30')->assertJsonPath('data.0.amount_minor', 300_000);

        $this->api('POST', "finance/recurring/{$r['id']}/skip", ['occurrence' => '2026-06-30'])->assertOk()->assertJsonPath('data.next_date', '2026-07-31');
        $this->assertSame(690_000, $balance());
    }

    public function test_schedules_follow_transaction_rules(): void
    {
        $a = $this->account();
        $b = $this->account('Bank');
        $base = ['account_id' => $a['id'], 'amount_minor' => 5, 'description' => 'x', 'frequency' => 'monthly', 'next_date' => '2026-07-01'];
        $this->api('POST', 'finance/recurring', ['type' => 'transfer'] + $base)->assertUnprocessable();
        $this->api('POST', 'finance/recurring', ['type' => 'expense', 'category_id' => $this->categoryId('Gaji')] + $base)->assertUnprocessable();
        $this->api('POST', 'finance/recurring', ['type' => 'expense', 'frequency' => 'hourly'] + $base)->assertUnprocessable();

        $r = $this->make('finance/recurring', ['type' => 'transfer', 'to_account_id' => $b['id']] + $base);
        $this->api('PATCH', "finance/recurring/{$r['id']}", ['amount_minor' => 9])->assertOk()->assertJsonPath('data.to_amount_minor', 9);
        $this->api('PATCH', "finance/recurring/{$r['id']}", ['type' => 'expense'])->assertOk()->assertJsonPath('data.to_account_id', null);
        $this->api('DELETE', "finance/accounts/{$a['id']}")->assertConflict();
        $this->api('DELETE', "finance/recurring/{$r['id']}")->assertNoContent();
        $this->api('DELETE', "finance/accounts/{$a['id']}")->assertNoContent();
        $this->api('GET', 'account/export')->assertOk()->assertJsonStructure(['data' => ['recurring_transactions']]);
    }

    public function test_a_routine_can_be_renamed(): void
    {
        $r = $this->make('routines', ['name' => 'Pagi', 'time_of_day' => 'morning']);
        $this->api('PATCH', "routines/{$r['id']}", ['name' => 'Malam', 'time_of_day' => 'evening'])->assertOk()->assertJsonPath('data.name', 'Malam');
        $this->api('PATCH', "routines/{$r['id']}", ['name' => ''])->assertUnprocessable();
    }
}
