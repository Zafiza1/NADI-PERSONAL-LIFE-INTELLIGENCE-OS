<?php

namespace App\Modules\Memory;

use App\Modules\Identity\User;
use App\Modules\Timeline\LifeEventOccurred;
use App\Shared\VersionConflict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class MemoryService
{
    public function query(User $user, array $f = []): Builder
    {
        $term = trim($f['q'] ?? '');

        return Memory::ownedBy($user)->with(Memory::WITH)
            ->when(true, fn ($q) => ($f['archived'] ?? false) ? $q->whereNotNull('archived_at') : $q->whereNull('archived_at'))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['favorite'] ?? null, fn ($q) => $q->where('is_favorite', true))
            ->when($f['tag'] ?? null, fn ($q, $v) => $q->whereHas('tags', fn ($q) => $q->where('name', mb_strtolower($v))))
            ->when($f['project_id'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->when($f['goal_id'] ?? null, fn ($q, $v) => $q->where('goal_id', $v))
            ->when($term !== '', function ($q) use ($term) {
                $ts = self::prefixQuery($term);
                if ($ts === null) {
                    return $q->whereRaw('false');
                }
                $q->whereRaw("search @@ to_tsquery('simple', ?)", [$ts])
                    ->orderByRaw("ts_rank(search, to_tsquery('simple', ?)) DESC", [$ts]);
            })
            ->orderByDesc('updated_at');
    }

    /** "rencana lib" becomes 'rencana':* & 'lib':* so results appear while typing. */
    public static function prefixQuery(string $term, string $operator = ' & '): ?string
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($term), $m);
        $words = array_slice(array_unique($m[0]), 0, 12);

        return $words ? implode($operator, array_map(fn ($w) => "$w:*", $words)) : null;
    }

    public function create(User $user, array $data): Memory
    {
        return $this->write($user, null, $data);
    }

    public function update(Memory $memory, array $data): Memory
    {
        return $this->write($memory->user, $memory, $data);
    }

    private function write(User $user, ?Memory $memory, array $data): Memory
    {
        return DB::transaction(function () use ($user, $memory, $data) {
            if ($memory) {
                $memory = Memory::whereKey($memory->id)->lockForUpdate()->with(Memory::WITH)->firstOrFail();
                VersionConflict::check($memory, $data['version'] ?? null);
            }
            $attributes = collect($data)->except(['tags', 'decision', 'version', 'archived'])->all();
            if (array_key_exists('archived', $data)) {
                $attributes['archived_at'] = $data['archived'] ? now() : null;
            }

            $isNew = $memory === null;
            if ($isNew) {
                $memory = Memory::createFor($user, $attributes);
            } else {
                $memory->fill($attributes);
                $memory->version++;
                $memory->save();
            }
            if (isset($data['tags'])) {
                $this->syncTags($user, $memory, $data['tags']);
            }
            if ($memory->type === 'decision') {
                $fields = ($data['decision'] ?? []) + ($isNew ? ['decided_on' => $user->today()->toDateString()] : []);
                Decision::updateOrCreate(['memory_id' => $memory->id], $fields + ['user_id' => $user->id]);
            } else {
                Decision::where('memory_id', $memory->id)->delete();
            }
            if ($isNew) {
                LifeEventOccurred::dispatch($memory, $memory->type === 'decision' ? 'decision.recorded' : 'memory.created', $memory->title);
            }

            return $memory->refresh()->load(Memory::WITH);
        });
    }

    private function syncTags(User $user, Memory $memory, array $names): void
    {
        $ids = collect($names)->map(fn ($n) => mb_strtolower(trim($n)))->filter()->unique()
            ->map(fn ($n) => (Tag::ownedBy($user)->where('name', $n)->first() ?? Tag::createFor($user, ['name' => $n]))->id);
        $memory->tags()->sync($ids->mapWithKeys(fn ($id) => [$id => ['user_id' => $user->id]]));
        Tag::ownedBy($user)->whereDoesntHave('memories')->delete();
    }
}
