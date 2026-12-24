<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OwnershipTest extends TestCase
{
    /** One record of every kind, belonging to Budi. */
    private function records(): array
    {
        $a = $this->account();
        $project = $this->make('projects', ['name' => 'P']);
        $milestone = $this->make("projects/{$project['id']}/milestones", ['name' => 'M']);
        $task = $this->make('tasks', ['title' => 'T']);
        $memory = $this->make('memories', ['title' => 'Mem']);
        $capture = $this->make('captures', ['content' => 'harus kirim laporan']);

        return [
            'task' => "tasks/{$task['id']}", 'project' => "projects/{$project['id']}", 'milestone' => "milestones/{$milestone['id']}",
            'goal' => 'goals/'.$this->make('goals', ['name' => 'G'])['id'],
            'event' => 'calendar/'.$this->make('calendar', ['title' => 'E', 'starts_at' => '2026-06-10T10:00:00+07:00', 'ends_at' => '2026-06-10T11:00:00+07:00'])['id'],
            'account' => "finance/accounts/{$a['id']}",
            'transaction' => 'finance/transactions/'.$this->make('finance/transactions', ['type' => 'income', 'account_id' => $a['id'], 'amount_minor' => 5, 'date' => '2026-06-10', 'description' => 'd'])['id'],
            'recurring' => 'finance/recurring/'.$this->make('finance/recurring', ['type' => 'expense', 'account_id' => $a['id'], 'amount_minor' => 5, 'description' => 'Sewa', 'frequency' => 'monthly', 'next_date' => '2026-06-10'])['id'],
            'budget' => 'finance/budgets/'.$this->make('finance/budgets', ['month' => '2026-06', 'amount_minor' => 5])['id'],
            'category' => 'finance/categories/'.$this->categoryId('Makanan'),
            'memory' => "memories/{$memory['id']}",
            'habit' => 'habits/'.$this->make('habits', ['name' => 'H', 'weekdays' => [1]])['id'],
            'routine' => 'routines/'.$this->make('routines', ['name' => 'R'])['id'],
            'skill' => 'skills/'.$this->make('skills', ['name' => 'S'])['id'],
            'capture' => "captures/{$capture['id']}",
            'relationship' => 'relationships/'.$this->make('relationships', ['from_id' => $task['id'], 'to_id' => $memory['id']])['id'],
            'proposal' => "ai/proposals/{$capture['proposals'][0]['id']}/approve",
        ];
    }

    public function test_another_user_cannot_read_change_or_delete_anything(): void
    {
        $records = $this->records();
        $this->actingAs($this->makeUser('sari@example.test'));

        foreach (['tasks', 'projects', 'goals', 'finance/accounts', 'finance/transactions', 'finance/recurring', 'finance/budgets', 'memories', 'habits', 'routines', 'skills', 'captures', 'timeline', 'ai/proposals', 'search?q=Mem', 'calendar?from=2026-06-01&to=2026-06-30'] as $list) {
            $this->api('GET', $list)->assertOk()->assertJsonCount(0, 'data');
        }
        foreach ($records as $kind => $path) {
            if ($kind === 'proposal') {
                $this->api('POST', $path)->assertNotFound();

                continue;
            }
            $this->api('DELETE', $path)->assertNotFound();
            if (in_array($kind, ['task', 'project', 'goal', 'memory', 'event', 'transaction'])) {
                $this->api('GET', $path)->assertNotFound();
            }
            if (in_array($kind, ['task', 'project', 'goal', 'memory', 'milestone', 'event', 'account', 'transaction', 'recurring', 'habit', 'routine', 'skill'])) {
                $this->api('PATCH', $path, ['title' => 'x', 'name' => 'x'])->assertNotFound();
            }
        }
        $this->api('POST', $records['recurring'].'/record', ['occurrence' => '2026-06-10', 'date' => '2026-06-10'])->assertNotFound();
        $this->api('GET', 'nodes/'.basename($records['task']).'/context')->assertNotFound();
    }

    public function test_records_cannot_link_to_another_users_records(): void
    {
        $records = $this->records();
        $id = fn ($k) => basename($records[$k]);
        $sari = $this->makeUser('sari@example.test');
        $this->actingAs($sari);
        $own = $this->account();
        $task = $this->make('tasks', ['title' => 'Milik Sari']);

        $this->api('POST', 'tasks', ['title' => 'x', 'project_id' => $id('project')])->assertJsonValidationErrorFor('project_id', 'error.details');
        $this->api('POST', 'tasks', ['title' => 'x', 'milestone_id' => $id('milestone')])->assertUnprocessable();
        $this->api('POST', 'memories', ['title' => 'x', 'goal_id' => $id('goal')])->assertUnprocessable();
        $this->api('POST', 'relationships', ['from_id' => $task['id'], 'to_id' => $id('memory')])->assertUnprocessable();
        $this->api('POST', 'finance/transactions', ['type' => 'transfer', 'account_id' => $own['id'], 'to_account_id' => $id('account'), 'amount_minor' => 1, 'date' => '2026-06-10', 'description' => 'x'])->assertUnprocessable();
        $this->api('POST', 'finance/transactions', ['type' => 'income', 'account_id' => $id('account'), 'amount_minor' => 1, 'date' => '2026-06-10', 'description' => 'x'])->assertUnprocessable();

        // Even code that skips validation is stopped by the composite foreign key.
        $this->expectException(QueryException::class);
        DB::table('tasks')->where('id', $task['id'])->update(['project_id' => $id('project')]);
    }

    public function test_user_id_in_the_request_is_ignored(): void
    {
        $sari = $this->makeUser('sari@example.test');
        $task = $this->make('tasks', ['title' => 'T', 'user_id' => $sari->id]);
        $this->assertDatabaseHas('tasks', ['id' => $task['id'], 'user_id' => $this->user->id]);
    }
}
