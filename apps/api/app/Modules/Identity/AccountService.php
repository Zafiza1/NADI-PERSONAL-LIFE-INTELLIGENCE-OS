<?php

namespace App\Modules\Identity;

use App\Modules\Finance\Category;
use App\Modules\Projects\LifeArea;
use App\Shared\Audit;
use Illuminate\Support\Facades\DB;

final class AccountService
{
    private const LIFE_AREAS = ['Karier', 'Keuangan', 'Kesehatan', 'Keluarga', 'Pembelajaran', 'Pribadi'];

    private const CATEGORIES = [
        'expense' => ['Makanan', 'Transportasi', 'Belanja', 'Tagihan', 'Hiburan', 'Kesehatan', 'Pendidikan', 'Rumah', 'Lainnya'],
        'income' => ['Gaji', 'Usaha', 'Hadiah', 'Investasi', 'Lainnya'],
    ];

    public function registrationOpen(): bool
    {
        return config('nadi.allow_registration') || ! User::query()->exists();
    }

    public function register(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = User::create($data);
            $user->settings()->create([]);
            foreach (self::LIFE_AREAS as $i => $name) {
                LifeArea::createFor($user, ['name' => $name, 'position' => $i]);
            }
            foreach (self::CATEGORIES as $kind => $names) {
                foreach ($names as $name) {
                    Category::createFor($user, compact('name', 'kind'));
                }
            }
            Audit::log($user->id, 'auth.registered');

            return $user->load('settings');
        });
    }

    /** Everything NADI stores about the user, table by table. Secrets are excluded. */
    public function export(User $user): array
    {
        $tables = [
            'user_settings', 'life_areas', 'goals', 'projects', 'project_milestones', 'tasks', 'calendar_events',
            'financial_accounts', 'financial_categories', 'financial_transactions', 'recurring_transactions', 'budgets',
            'memories', 'decisions', 'memory_tags', 'memory_tag_relations', 'routines', 'habits', 'habit_logs', 'skills',
            'captures', 'life_events', 'life_relationships', 'ai_conversations', 'ai_messages', 'ai_action_proposals',
            'simulation_scenarios', 'audit_logs',
        ];
        $data = [];
        foreach ($tables as $table) {
            $data[$table] = DB::table($table)->where('user_id', $user->id)->get()
                ->map(fn ($row) => collect((array) $row)->except(['user_id', 'search'])->all())->all();
        }
        Audit::log($user->id, 'account.exported');

        return [
            'format' => 'nadi-export', 'version' => 1, 'exported_at' => now()->toIso8601String(),
            'money' => 'Kolom *_minor adalah bilangan bulat dalam satuan terkecil mata uang.',
            'profile' => $user->only(['name', 'email', 'created_at']), 'data' => $data,
        ];
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete(); // every personal table cascades from users
        });
    }
}
