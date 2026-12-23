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
        // Registry of every connectable record. A node shares its id with the record, which gives
        // relationships and timeline events real foreign keys instead of unverifiable polymorphic ones.
        Schema::create('life_nodes', function (Blueprint $t) {
            S::owned($t);
            $t->string('type', 20);
            $t->string('title', 255);
            $t->timestampsTz();
            $t->index(['user_id', 'type']);
        });
        S::oneOf('life_nodes', 'type', ['goal', 'project', 'milestone', 'task', 'event', 'memory', 'transaction', 'habit', 'capture']);

        Schema::create('life_relationships', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('from_id');
            $t->uuid('to_id');
            $t->string('kind', 20)->default('related');
            $t->string('note', 255)->nullable();
            $t->timestampsTz();
            $t->unique(['from_id', 'to_id']);
        });
        S::ownedForeign('life_relationships', 'from_id', 'life_nodes', 'cascade');
        S::ownedForeign('life_relationships', 'to_id', 'life_nodes', 'cascade');
        S::oneOf('life_relationships', 'kind', ['related', 'supports', 'blocks', 'inspired_by']);
        DB::statement('ALTER TABLE life_relationships ADD CONSTRAINT life_relationships_not_self CHECK (from_id <> to_id)');

        Schema::create('life_events', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('node_id');
            $t->string('kind', 40);
            $t->string('title', 255);
            $t->jsonb('meta')->nullable();
            $t->timestampTz('occurred_at');
            $t->index(['user_id', 'occurred_at']);
        });
        S::ownedForeign('life_events', 'node_id', 'life_nodes', 'cascade');

        Schema::create('life_areas', function (Blueprint $t) {
            S::owned($t);
            $t->string('name', 80);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestampsTz();
            $t->unique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        foreach (['life_areas', 'life_events', 'life_relationships', 'life_nodes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
