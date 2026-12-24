<?php

namespace Tests\Feature;

use Tests\TestCase;

class PlanningTest extends TestCase
{
    public function test_task_lifecycle_reaches_dashboard_and_timeline(): void
    {
        $task = $this->make('tasks', ['title' => 'Kirim laporan', 'due_date' => '2026-06-10', 'priority' => 'high']);
        $this->api('GET', 'dashboard')->assertJsonPath('data.priorities.0.title', 'Kirim laporan')->assertJsonPath('data.counts.open', 1);

        $done = $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'completed', 'version' => 1])->assertOk();
        $done->assertJsonPath('data.version', 2);
        $this->assertNotNull($done->json('data.completed_at'));
        $this->api('GET', 'dashboard')->assertJsonCount(0, 'data.priorities');
        $this->api('GET', 'timeline')->assertJsonFragment(['kind' => 'task.completed']);
        $this->api('GET', 'dashboard/review')->assertJsonPath('data.completed.0.title', 'Kirim laporan');

        $this->api('PATCH', "tasks/{$task['id']}", ['status' => 'pending'])->assertJsonPath('data.completed_at', null);
        $this->api('DELETE', "tasks/{$task['id']}")->assertNoContent();
        $this->api('GET', 'timeline')->assertJsonCount(0, 'data');
    }

    public function test_filters_and_search(): void
    {
        $this->make('tasks', ['title' => 'Terlambat', 'due_date' => '2026-06-01']);
        $this->make('tasks', ['title' => 'Nanti', 'due_date' => '2026-06-20', 'priority' => 'urgent']);
        $this->make('tasks', ['title' => 'Diskon 50%']);

        $titles = fn ($q) => array_column($this->api('GET', "tasks?$q")->assertOk()->json('data'), 'title');
        $this->assertSame(['Terlambat'], $titles('scope=overdue'));
        $this->assertSame(['Nanti'], $titles('scope=upcoming'));
        $this->assertSame(['Diskon 50%'], $titles('q=50%25'));
        $this->assertSame('Nanti', $titles('sort=priority')[0]);
        $this->assertSame(['Terlambat'], $titles('per_page=1'));
        $this->api('GET', 'tasks?scope=nonsense')->assertUnprocessable();
    }

    public function test_stale_edit_is_refused_with_the_current_version(): void
    {
        $task = $this->make('tasks', ['title' => 'A']);
        $this->api('PATCH', "tasks/{$task['id']}", ['title' => 'Dari ponsel', 'version' => 1])->assertOk();
        $this->api('PATCH', "tasks/{$task['id']}", ['title' => 'Dari laptop', 'version' => 1])->assertConflict()
            ->assertJsonPath('error.code', 'VERSION_CONFLICT')->assertJsonPath('error.current.title', 'Dari ponsel');
        $this->assertDatabaseHas('tasks', ['title' => 'Dari ponsel']);
    }

    public function test_project_and_goal_progress_follow_completed_work(): void
    {
        $goal = $this->make('goals', ['name' => 'Karier']);
        $project = $this->make('projects', ['name' => 'Portofolio', 'goal_id' => $goal['id']]);
        $m = $this->make("projects/{$project['id']}/milestones", ['name' => 'Desain']);
        $t1 = $this->make('tasks', ['title' => '1', 'milestone_id' => $m['id']]);
        $this->assertSame($project['id'], $t1['project_id'], 'milestone decides the project');
        $this->make('tasks', ['title' => '2', 'project_id' => $project['id']]);
        $this->make('tasks', ['title' => '3', 'project_id' => $project['id'], 'status' => 'cancelled']);

        $this->api('PATCH', "tasks/{$t1['id']}", ['status' => 'completed']);
        $this->api('GET', "projects/{$project['id']}")->assertJsonPath('data.progress', 50)->assertJsonPath('data.progress_source', 'tasks');
        $this->api('GET', "goals/{$goal['id']}")->assertJsonPath('data.progress', 50);
        $this->api('PATCH', "projects/{$project['id']}", ['progress_override' => 80])->assertJsonPath('data.progress', 80);
        $this->api('PATCH', "projects/{$project['id']}", ['progress_override' => null])->assertJsonPath('data.progress', 50);

        $context = $this->api('GET', "nodes/{$project['id']}/context")->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['goal', 'milestone', 'task', 'task', 'task'], array_column(array_column($context, 'node'), 'type'));

        $this->api('DELETE', "projects/{$project['id']}")->assertNoContent();
        $this->assertDatabaseHas('tasks', ['title' => '2', 'project_id' => null]);
        $this->assertDatabaseMissing('life_nodes', ['type' => 'milestone']);
    }

    public function test_dates_must_be_in_order(): void
    {
        $this->api('POST', 'tasks', ['title' => 'x', 'start_date' => '2026-06-12', 'due_date' => '2026-06-11'])->assertUnprocessable();
        $this->api('POST', 'projects', ['name' => 'x', 'start_date' => '2026-06-12', 'deadline' => '2026-06-11'])->assertUnprocessable();
        $this->api('POST', 'calendar', ['title' => 'x', 'starts_at' => '2026-06-12T10:00:00Z', 'ends_at' => '2026-06-12T10:00:00Z'])->assertUnprocessable();
    }

    public function test_memory_search_tags_decisions_and_manual_links(): void
    {
        $m = $this->make('memories', ['title' => 'Resep rendang', 'body' => 'Santan dan lengkuas', 'tags' => ['Dapur', 'dapur ', 'keluarga']]);
        $this->assertSame(['dapur', 'keluarga'], array_column($m['tags'], 'name'));
        $d = $this->make('memories', ['type' => 'decision', 'title' => 'Pindah kota', 'decision' => ['rationale' => 'Dekat keluarga', 'review_on' => '2026-06-09']]);
        $this->assertSame('2026-06-10', $d['decision']['decided_on']);
        $this->api('GET', 'dashboard')->assertJsonFragment(['text' => '1 keputusan sudah waktunya ditinjau.']);

        $this->api('GET', 'memories?q=lengk')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Resep rendang');
        $this->api('GET', 'memories?tag=dapur')->assertJsonCount(1, 'data');
        $this->api('GET', "memories?q=':*&!")->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'search?q=santan')->assertJsonPath('data.0.id', $m['id']);

        $link = $this->make('relationships', ['from_id' => $m['id'], 'to_id' => $d['id'], 'kind' => 'inspired_by']);
        $this->assertSame($link['id'], $this->make('relationships', ['from_id' => $d['id'], 'to_id' => $m['id']])['id'], 'no duplicate in reverse');
        $this->api('GET', "nodes/{$d['id']}/context")->assertJsonPath('data.0.node.title', 'Resep rendang');

        $this->api('PATCH', "memories/{$m['id']}", ['archived' => true, 'tags' => []])->assertOk();
        $this->api('GET', 'memories')->assertJsonCount(1, 'data');
        $this->api('GET', 'memories?archived=1')->assertJsonCount(1, 'data');
        $this->api('GET', 'tags')->assertJsonCount(0, 'data');
    }

    public function test_habits_count_each_day_once(): void
    {
        $h = $this->make('habits', ['name' => 'Baca', 'weekdays' => [1, 2, 3, 4, 5, 6, 7]]);
        $this->api('PUT', "habits/{$h['id']}/log", ['done' => true, 'date' => '2026-06-09'])->assertOk();
        $this->api('PUT', "habits/{$h['id']}/log", ['done' => true])->assertJsonPath('data.streak', 2);
        $this->api('PUT', "habits/{$h['id']}/log", ['done' => true])->assertJsonPath('data.streak', 2);
        $this->assertDatabaseCount('habit_logs', 2);
        $this->api('PUT', "habits/{$h['id']}/log", ['done' => false])->assertJsonPath('data.streak', 1);
        $this->api('GET', 'timeline')->assertJsonCount(1, 'data');
        $this->api('PUT', "habits/{$h['id']}/log", ['done' => true, 'date' => '2026-06-11'])->assertUnprocessable();
    }

    public function test_today_follows_the_users_timezone(): void
    {
        $this->travelTo('2026-06-10 18:00:00'); // already 11 June in Jakarta
        $this->api('GET', 'dashboard')->assertJsonPath('data.date', '2026-06-11');
        $this->api('PATCH', 'settings', ['timezone' => 'Europe/London']);
        $this->user->refresh();
        $this->api('GET', 'dashboard')->assertJsonPath('data.date', '2026-06-10');
    }

    public function test_a_routine_can_be_changed_by_its_owner_only(): void
    {
        $r = $this->make('routines', ['name' => 'Pagi', 'time_of_day' => 'morning']);
        $this->api('PATCH', "routines/{$r['id']}", ['name' => 'Malam', 'time_of_day' => 'evening'])->assertOk()
            ->assertJsonPath('data.name', 'Malam')->assertJsonPath('data.time_of_day', 'evening');
        $this->api('PATCH', "routines/{$r['id']}", ['name' => ''])->assertUnprocessable();
        $this->actingAs($this->makeUser('sari@example.test'));
        $this->api('PATCH', "routines/{$r['id']}", ['name' => 'x'])->assertNotFound();
    }
}
