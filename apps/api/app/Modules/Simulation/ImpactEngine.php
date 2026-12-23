<?php

namespace App\Modules\Simulation;

use App\Modules\Finance\FinanceService;
use App\Modules\Finance\Money;
use App\Modules\Identity\User;
use Carbon\CarbonImmutable;

/**
 * What-if comparisons from rules and arithmetic. Each figure is tagged "calculated" (follows from
 * stored data and the user's inputs) or "estimate" (extrapolates). It compares; it never recommends.
 */
final class ImpactEngine
{
    public function __construct(private ScheduleAnalyzer $schedule, private FinanceService $finance) {}

    public function newProject(User $user, array $a): array
    {
        $start = CarbonImmutable::parse($a['start_date'], $user->settings->timezone);
        $delay = (int) $a['delay_weeks'];
        $length = $a['weeks'] * 7;
        $horizon = min(182, $length + $delay * 7);
        $perDay = intdiv($a['hours_per_week'] * 60 + 6, 7); // rounded up, never understated
        $hours = $a['hours_per_week'] * $a['weeks'];
        $work = fn (CarbonImmutable $s) => [['start' => $s, 'days' => $length, 'minutes_per_day' => $perDay]];
        $runs = [
            'without' => ['Tanpa proyek ini', null, []],
            'planned' => ['Mulai sesuai rencana', $start, $work($start)],
        ];
        if ($delay) {
            $runs['delayed'] = ["Mulai ditunda $delay minggu", $start->addWeeks($delay), $work($start->addWeeks($delay))];
        }

        $base = $this->schedule->workload($user, $start, $horizon);
        $scenarios = [];
        foreach ($runs as $key => [$name, $begins, $extra]) {
            $w = $extra ? $this->schedule->workload($user, $start, $horizon, $extra) : $base;
            $added = $w['overloaded_days'] - $base['overloaded_days'];
            $peak = collect($w['days'])->sortByDesc('percent')->first();
            $metrics = [
                $this->metric('Hari melebihi kapasitas', "{$w['overloaded_days']} dari $horizon hari"),
                $this->metric('Hari terberat', $peak['percent'] ? "{$peak['percent']}% (".CarbonImmutable::parse($peak['date'])->locale('id')->isoFormat('D MMM').')' : '0%'),
                $this->metric('Rata-rata beban', intdiv(array_sum(array_column($w['days'], 'percent')), $horizon).'%'),
            ];
            if ($begins) {
                $metrics[] = $this->metric('Selesai', $begins->addDays($length - 1)->toDateString());
                if ($a['value_minor'] ?? null) {
                    $metrics[] = $this->metric('Nilai per jam', Money::format(intdiv($a['value_minor'], $hours), $user->settings->currency));
                }
            }
            $scenarios[] = [
                'key' => $key, 'name' => $name, 'metrics' => $metrics, 'overloaded_days' => $w['overloaded_days'],
                'impact' => match (true) {
                    ! $begins => 'Beban tetap seperti komitmen yang sudah ada.',
                    $added > 0 => "Menambah $added hari yang melebihi kapasitas Anda.",
                    default => 'Muat dalam kapasitas harian tanpa menambah hari yang kelebihan beban.',
                },
                'benefits' => array_values(array_filter([
                    ! $begins ? 'Waktu tersedia untuk komitmen yang ada.' : null,
                    $begins && ($a['value_minor'] ?? null) ? 'Nilai proyek '.Money::format($a['value_minor'], $user->settings->currency).'.' : null,
                    $key === 'delayed' ? "Memberi jeda $delay minggu untuk menyelesaikan pekerjaan yang ada." : null,
                ])),
                'risks' => array_values(array_filter([
                    ! $begins && ($a['value_minor'] ?? null) ? 'Tidak memperoleh nilai proyek ini.' : null,
                    $begins && $added > 0 ? 'Tugas lain berisiko mundur pada hari-hari yang kelebihan beban.' : null,
                    $key === 'delayed' ? 'Bergantung pada kesediaan pihak lain menunggu.' : null,
                ])),
            ];
        }
        $deadlines = collect($this->schedule->deadlines($user, max(0, (int) round($user->today()->diffInDays($start->addDays($horizon - 1), false)))))
            ->where('date', '>=', $start->toDateString())->values();

        return [
            'scenarios' => $scenarios,
            'assumptions' => [
                "Proyek \"{$a['name']}\": {$a['hours_per_week']} jam/minggu selama {$a['weeks']} minggu ($hours jam), dibagi rata $perDay menit per hari.",
                ...$base['assumptions'],
            ],
            'sources' => [
                ['label' => 'Tugas terbuka', 'count' => $base['tasks_considered'], 'to' => '/planning'],
                ['label' => 'Acara kalender dalam periode', 'count' => $base['events_considered'], 'to' => '/planning'],
                ['label' => 'Tenggat dalam periode', 'count' => $deadlines->count(), 'to' => '/planning', 'items' => $deadlines->take(8)->all()],
            ],
            'limitations' => [
                'Hanya menghitung pekerjaan yang sudah tercatat di NADI.',
                'Tidak memperhitungkan energi, kesulitan tugas, atau pekerjaan baru yang muncul kemudian.',
                'Ini perhitungan aritmetika, bukan prediksi. Keputusan tetap di tangan Anda.',
            ],
        ];
    }

    public function purchase(User $user, array $a): array
    {
        $currency = $user->settings->currency;
        $amount = (int) $a['amount_minor'];
        $categoryId = $a['category_id'] ?? null;
        $now = $this->finance->summary($user);
        $month = CarbonImmutable::parse($now['month'].'-01');
        $next = $month->addMonth();
        $history = collect($now['trend'])->slice(0, 5)->filter(fn ($m) => $m['income_minor'] || $m['expense_minor'])->take(-3);
        $averageNet = $history->isEmpty() ? null : intdiv($history->sum('net_minor'), $history->count());
        $fmt = fn (int $v) => Money::format($v, $currency);

        $budgetFor = function (CarbonImmutable $m) use ($user, $categoryId, $currency) {
            $budgets = $this->finance->budgets($user, $m->format('Y-m'))->where('currency', $currency);

            return $budgets->firstWhere('category_id', $categoryId) ?? $budgets->firstWhere('category_id', null);
        };
        $build = function (string $key, string $name, int $spend, CarbonImmutable $m, int $balance, string $balanceKind) use ($budgetFor, $fmt, $now, $month) {
            $budget = $budgetFor($m);
            $remaining = $budget ? $budget['remaining_minor'] - $spend : null;
            $metrics = [$this->metric($m->eq($month) ? 'Saldo setelahnya' : 'Perkiraan saldo setelahnya', $fmt($balance - $spend), $balanceKind)];
            if ($budget) {
                $metrics[] = $this->metric('Sisa anggaran '.($budget['category']['name'] ?? 'total').' '.$m->format('Y-m'), $fmt($remaining));
            }
            if ($m->eq($month)) {
                $metrics[] = $this->metric('Arus kas bersih bulan ini', $fmt($now['net_minor'] - $spend));
            }

            return [
                'key' => $key, 'name' => $name, 'metrics' => $metrics,
                'impact' => match (true) {
                    $spend === 0 => 'Keuangan bulan ini tidak berubah.',
                    $balance - $spend < 0 => 'Saldo tidak mencukupi untuk pembelian ini.',
                    $remaining !== null && $remaining < 0 => 'Melewati anggaran sebesar '.$fmt(-$remaining).'.',
                    $remaining !== null => 'Masih di dalam anggaran.',
                    default => 'Mengurangi saldo; belum ada anggaran untuk dibandingkan.',
                },
                'benefits' => $spend === 0 ? ['Saldo dan anggaran tetap utuh.'] : ($m->gt($month) ? ['Tidak membebani anggaran bulan ini.', 'Ada waktu untuk mempertimbangkan ulang.'] : ['Kebutuhan terpenuhi sekarang.']),
                'risks' => array_values(array_filter([
                    $spend && $balance - $spend < 0 ? 'Memerlukan utang atau dana lain.' : null,
                    $spend && $remaining !== null && $remaining < 0 ? 'Anggaran terlampaui.' : null,
                    $spend && $m->gt($month) ? 'Harga atau ketersediaan bisa berubah.' : null,
                    $spend === 0 ? 'Kebutuhan belum terpenuhi.' : null,
                ])),
            ];
        };
        $balance = $now['total_balance_minor'];

        return [
            'scenarios' => [
                $build('without', 'Tidak membeli', 0, $month, $balance, 'calculated'),
                $build('now', 'Beli bulan ini', $amount, $month, $balance, 'calculated'),
                $build('later', 'Beli bulan depan', $amount, $next, $balance + ($averageNet ?? 0), 'estimate'),
            ],
            'assumptions' => [
                "Pembelian \"{$a['name']}\" seharga {$fmt($amount)}, dibayar penuh dari saldo $currency.",
                $averageNet === null
                    ? 'Belum ada riwayat bulan sebelumnya, jadi saldo bulan depan dianggap sama dengan sekarang.'
                    : "Saldo bulan depan memakai rata-rata arus kas bersih {$history->count()} bulan terakhir: {$fmt($averageNet)}.",
            ],
            'sources' => [
                ['label' => "Saldo akun $currency", 'value' => $fmt($balance), 'to' => '/finance'],
                ['label' => "Arus kas {$now['month']}", 'value' => $fmt($now['net_minor']), 'to' => '/finance/transactions'],
                ['label' => 'Anggaran', 'count' => $this->finance->budgets($user)->count(), 'to' => '/finance/budgets'],
            ],
            'limitations' => [
                'Hanya memakai transaksi yang tercatat di NADI; tagihan yang belum dicatat tidak terlihat.',
                'Angka bertanda perkiraan mengandaikan kebiasaan beberapa bulan terakhir berlanjut.',
                'Keputusan tetap di tangan Anda.',
            ],
        ];
    }

    private function metric(string $label, string $value, string $kind = 'calculated'): array
    {
        return compact('label', 'value', 'kind');
    }
}
