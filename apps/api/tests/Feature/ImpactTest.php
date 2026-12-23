<?php

namespace Tests\Feature;

use Tests\TestCase;

class ImpactTest extends TestCase
{
    private function event(string $title, string $from, string $to)
    {
        return $this->api('POST', 'calendar', ['title' => $title, 'starts_at' => "2026-06-10T$from:00+07:00", 'ends_at' => "2026-06-10T$to:00+07:00"])->assertCreated();
    }

    public function test_conflicts_and_workload(): void
    {
        $this->event('Rapat', '10:00', '11:00')->assertJsonCount(0, 'meta.conflicts');
        $this->event('Dokter', '10:30', '12:00')->assertJsonPath('meta.conflicts.0.title', 'Rapat');
        $this->event('Makan', '12:00', '13:00')->assertJsonCount(0, 'meta.conflicts');
        $this->make('tasks', ['title' => 'Terlambat', 'due_date' => '2026-06-01', 'estimated_minutes' => 100]);
        $this->make('tasks', ['title' => 'Tersebar', 'due_date' => '2026-06-13', 'estimated_minutes' => 402]);
        $this->make('tasks', ['title' => 'Tanpa estimasi', 'due_date' => '2026-06-10']);
        $this->make('tasks', ['title' => 'Tanpa tenggat']);

        $data = $this->api('GET', 'intelligence/impact')->assertOk()->json('data');
        $this->assertCount(1, $data['conflicts']);
        $this->assertSame(30, $data['conflicts'][0]['overlap_minutes']);
        $day = $data['workload']['days'][0];
        $this->assertSame(180, $day['event_minutes'], 'overlapping time counted once');
        $this->assertSame(100 + 101 + 60, $day['task_minutes']);
        $this->assertSame('over', $day['level']); // 441 of 360 minutes
        $this->assertSame([101, 100, 100, 0], array_column(array_slice($data['workload']['days'], 1, 4), 'task_minutes'));
        $this->assertSame(1, $data['workload']['unscheduled']['count']);
        $this->assertSame(['Terlambat', 'Tanpa estimasi', 'Tersebar'], array_column($data['deadlines'], 'title'));
        $this->assertSame(-9, $data['deadlines'][0]['days_left']);
    }

    public function test_new_project_scenarios_are_traceable(): void
    {
        $this->make('tasks', ['title' => 'Besar', 'start_date' => '2026-06-10', 'due_date' => '2026-06-16', 'estimated_minutes' => 7 * 300]);
        $r = $this->api('POST', 'intelligence/simulate', ['kind' => 'new_project', 'name' => 'Klien A', 'hours_per_week' => 14, 'weeks' => 2, 'start_date' => '2026-06-10', 'delay_weeks' => 1, 'value_minor' => 2_800_000, 'save' => true])->assertOk();
        $s = collect($r->json('data.scenarios'))->keyBy('key');
        $this->assertSame([0, 7, 0], [$s['without']['overloaded_days'], $s['planned']['overloaded_days'], $s['delayed']['overloaded_days']]);
        $this->assertContains(['label' => 'Nilai per jam', 'value' => 'Rp100.000', 'kind' => 'calculated'], $s['planned']['metrics']);
        $this->assertSame(1, $r->json('data.sources.0.count'));
        $this->assertNotEmpty($r->json('data.limitations'));
        $this->api('GET', 'intelligence/scenarios')->assertJsonCount(1, 'data');
        $this->assertDatabaseCount('projects', 0);
    }

    public function test_purchase_scenarios_use_budget_and_label_estimates(): void
    {
        $a = $this->account('Kas', 1_000_000);
        $cat = $this->categoryId('Belanja');
        $this->make('finance/budgets', ['month' => '2026-06', 'category_id' => $cat, 'amount_minor' => 300_000]);
        $this->make('finance/transactions', ['type' => 'income', 'account_id' => $a['id'], 'amount_minor' => 400_000, 'date' => '2026-05-10', 'description' => 'x']);
        $s = collect($this->api('POST', 'intelligence/simulate', ['kind' => 'purchase', 'name' => 'Sepatu', 'amount_minor' => 500_000, 'category_id' => $cat])->assertOk()->json('data.scenarios'))->keyBy('key');
        $this->assertSame(['label' => 'Saldo setelahnya', 'value' => 'Rp900.000', 'kind' => 'calculated'], $s['now']['metrics'][0]);
        $this->assertSame('Melewati anggaran sebesar Rp200.000.', $s['now']['impact']);
        $this->assertSame(['label' => 'Perkiraan saldo setelahnya', 'value' => 'Rp1.300.000', 'kind' => 'estimate'], $s['later']['metrics'][0]);
        $this->api('GET', 'intelligence/scenarios')->assertJsonCount(0, 'data');
    }
}
