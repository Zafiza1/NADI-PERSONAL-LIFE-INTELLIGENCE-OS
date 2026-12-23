<?php

use App\Shared\SchemaHelper as S;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memories', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('project_id')->nullable();
            $t->uuid('goal_id')->nullable();
            $t->string('type', 20)->default('note');
            $t->string('title', 255);
            $t->text('body')->nullable();
            $t->boolean('is_favorite')->default(false);
            $t->timestampTz('archived_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestampsTz();
            $t->index(['user_id', 'updated_at']);
        });
        S::ownedForeign('memories', 'project_id', 'projects');
        S::ownedForeign('memories', 'goal_id', 'goals');
        S::oneOf('memories', 'type', ['note', 'idea', 'learning', 'reflection', 'decision', 'information']);
        // 'simple' keeps Indonesian and English words intact (PostgreSQL ships no Indonesian stop-word list).
        DB::statement("ALTER TABLE memories ADD COLUMN search tsvector GENERATED ALWAYS AS (
            setweight(to_tsvector('simple', title), 'A') || setweight(to_tsvector('simple', coalesce(body, '')), 'B')) STORED");
        DB::statement('CREATE INDEX memories_search_idx ON memories USING gin (search)');

        Schema::create('memory_tags', function (Blueprint $t) {
            S::owned($t);
            $t->string('name', 60);
            $t->timestampsTz();
            $t->unique(['user_id', 'name']);
        });
        Schema::create('memory_tag_relations', function (Blueprint $t) {
            $t->uuid('user_id');
            $t->uuid('memory_id');
            $t->uuid('tag_id');
            $t->primary(['memory_id', 'tag_id']);
        });
        S::ownedForeign('memory_tag_relations', 'memory_id', 'memories', 'cascade');
        S::ownedForeign('memory_tag_relations', 'tag_id', 'memory_tags', 'cascade');

        // Extra fields for memories of type "decision" (1:1).
        Schema::create('decisions', function (Blueprint $t) {
            $t->uuid('memory_id')->primary();
            $t->uuid('user_id');
            $t->text('rationale')->nullable();
            $t->text('alternatives')->nullable();
            $t->date('decided_on')->nullable();
            $t->date('review_on')->nullable();
            $t->timestampsTz();
        });
        S::ownedForeign('decisions', 'memory_id', 'memories', 'cascade');

        Schema::create('routines', function (Blueprint $t) {
            S::owned($t);
            $t->string('name', 120);
            $t->string('time_of_day', 10)->default('anytime');
            $t->timestampsTz();
        });
        S::oneOf('routines', 'time_of_day', ['morning', 'afternoon', 'evening', 'anytime']);

        Schema::create('habits', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('routine_id')->nullable();
            $t->string('name', 160);
            $t->jsonb('weekdays'); // ISO weekday numbers, 1 = Monday
            $t->timestampTz('archived_at')->nullable();
            $t->timestampsTz();
        });
        S::ownedForeign('habits', 'routine_id', 'routines');

        Schema::create('habit_logs', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('habit_id');
            $t->date('date');
            $t->timestampsTz();
            $t->unique(['habit_id', 'date']);
        });
        S::ownedForeign('habit_logs', 'habit_id', 'habits', 'cascade');

        Schema::create('skills', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('goal_id')->nullable();
            $t->string('name', 120);
            $t->unsignedTinyInteger('level')->default(1);
            $t->unsignedTinyInteger('target_level')->default(5);
            $t->text('notes')->nullable();
            $t->timestampsTz();
        });
        S::ownedForeign('skills', 'goal_id', 'goals');
        DB::statement('ALTER TABLE skills ADD CONSTRAINT skills_level_check CHECK (level BETWEEN 1 AND 10 AND target_level BETWEEN 1 AND 10)');
    }

    public function down(): void
    {
        foreach (['skills', 'habit_logs', 'habits', 'routines', 'decisions', 'memory_tag_relations', 'memory_tags', 'memories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
