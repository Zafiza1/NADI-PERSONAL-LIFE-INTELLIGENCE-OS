<?php

namespace App\Shared;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Every personal record carries user_id, and links between records use composite
 * (user_id, x_id) foreign keys, so PostgreSQL itself rejects cross-user references.
 */
final class SchemaHelper
{
    public static function owned(Blueprint $t): void
    {
        $t->uuid('id')->primary();
        $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
        $t->unique(['user_id', 'id']);
    }

    /** @param 'set null'|'cascade'|'no action' $onDelete */
    public static function ownedForeign(string $table, string $column, string $parent, string $onDelete = 'set null', string $parentKey = 'id'): void
    {
        $action = $onDelete === 'set null' ? "SET NULL ($column)" : strtoupper($onDelete);
        DB::statement("ALTER TABLE $table ADD CONSTRAINT {$table}_{$column}_owned_fk
            FOREIGN KEY (user_id, $column) REFERENCES $parent (user_id, $parentKey) ON DELETE $action");
        DB::statement("CREATE INDEX {$table}_{$column}_idx ON $table ($column)");
    }

    /** @param list<string> $values */
    public static function oneOf(string $table, string $column, array $values): void
    {
        $list = implode(',', array_map(fn ($v) => "'$v'", $values));
        DB::statement("ALTER TABLE $table ADD CONSTRAINT {$table}_{$column}_check CHECK ($column IN ($list))");
    }
}
