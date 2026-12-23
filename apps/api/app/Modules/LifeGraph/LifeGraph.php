<?php

namespace App\Modules\LifeGraph;

use App\Modules\Identity\User;
use Illuminate\Support\Facades\DB;

final class LifeGraph
{
    /** Structural links that already exist as foreign keys: [table, column, parent type]. */
    private const LINKS = [
        ['projects', 'goal_id', 'goal'],
        ['project_milestones', 'project_id', 'project'],
        ['tasks', 'project_id', 'project'],
        ['tasks', 'milestone_id', 'milestone'],
        ['tasks', 'goal_id', 'goal'],
        ['calendar_events', 'project_id', 'project'],
        ['financial_transactions', 'goal_id', 'goal'],
        ['memories', 'project_id', 'project'],
        ['memories', 'goal_id', 'goal'],
    ];

    private const TABLES = [
        'project' => 'projects', 'milestone' => 'project_milestones', 'task' => 'tasks',
        'event' => 'calendar_events', 'transaction' => 'financial_transactions', 'memory' => 'memories',
    ];

    /** Everything directly connected to a node, structural links and manual ones alike. */
    public function context(LifeNode $node): array
    {
        $related = [];
        foreach (self::LINKS as [$table, $column, $parentType]) {
            if ($parentType === $node->type) {
                foreach (LifeNode::whereIn('id', DB::table($table)->select('id')->where($column, $node->id))->latest()->limit(50)->get() as $n) {
                    $related[$n->id] = ['node' => $n, 'kind' => 'contains', 'relationship_id' => null];
                }
            }
            if ((self::TABLES[$node->type] ?? null) === $table) {
                $parent = LifeNode::find(DB::table($table)->where('id', $node->id)->value($column));
                if ($parent) {
                    $related[$parent->id] = ['node' => $parent, 'kind' => 'part_of', 'relationship_id' => null];
                }
            }
        }
        $links = LifeRelationship::where('from_id', $node->id)->orWhere('to_id', $node->id)->get();
        $others = LifeNode::whereIn('id', $links->map(fn ($l) => $l->from_id === $node->id ? $l->to_id : $l->from_id))->get()->keyBy('id');
        foreach ($links as $l) {
            $other = $others[$l->from_id === $node->id ? $l->to_id : $l->from_id];
            $related[$other->id] ??= ['node' => $other, 'kind' => $l->kind, 'relationship_id' => $l->id];
        }

        return array_values($related);
    }

    public function search(User $user, string $term, int $limit = 20): array
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        return LifeNode::ownedBy($user)->where('type', '!=', 'capture')
            ->where(fn ($q) => $q->where('title', 'ilike', $like)
                ->orWhereIn('id', DB::table('memories')->select('id')->where('user_id', $user->id)
                    ->whereRaw("search @@ websearch_to_tsquery('simple', ?)", [$term])))
            ->orderByRaw('title ilike ? desc', [addcslashes($term, '%_\\').'%'])->latest('updated_at')
            ->limit($limit)->get()->all();
    }
}
