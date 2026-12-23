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
        Schema::create('goals', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('life_area_id')->nullable();
            $t->string('name', 200);
            $t->text('description')->nullable();
            $t->date('target_date')->nullable();
            $t->string('status', 20)->default('active');
            $t->unsignedTinyInteger('progress_override')->nullable();
            $t->bigInteger('target_amount_minor')->nullable();
            $t->char('currency', 3)->nullable();
            $t->timestampsTz();
            $t->index(['user_id', 'status']);
        });
        S::ownedForeign('goals', 'life_area_id', 'life_areas');
        S::oneOf('goals', 'status', ['active', 'paused', 'achieved', 'dropped']);

        Schema::create('projects', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('goal_id')->nullable();
            $t->string('name', 200);
            $t->text('description')->nullable();
            $t->date('start_date')->nullable();
            $t->date('deadline')->nullable();
            $t->string('status', 20)->default('active');
            $t->unsignedTinyInteger('progress_override')->nullable();
            $t->timestampsTz();
            $t->index(['user_id', 'status']);
        });
        S::ownedForeign('projects', 'goal_id', 'goals');
        S::oneOf('projects', 'status', ['planned', 'active', 'on_hold', 'completed', 'cancelled']);

        Schema::create('project_milestones', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('project_id');
            $t->string('name', 200);
            $t->date('due_date')->nullable();
            $t->timestampTz('completed_at')->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestampsTz();
        });
        S::ownedForeign('project_milestones', 'project_id', 'projects', 'cascade');

        Schema::create('tasks', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('project_id')->nullable();
            $t->uuid('milestone_id')->nullable();
            $t->uuid('goal_id')->nullable();
            $t->string('title', 255);
            $t->text('description')->nullable();
            $t->string('status', 20)->default('pending');
            $t->string('priority', 10)->default('medium');
            $t->string('category', 60)->nullable();
            $t->date('start_date')->nullable();
            $t->date('due_date')->nullable();
            $t->unsignedInteger('estimated_minutes')->nullable();
            $t->timestampTz('completed_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestampsTz();
            $t->index(['user_id', 'status', 'due_date']);
        });
        S::ownedForeign('tasks', 'project_id', 'projects');
        S::ownedForeign('tasks', 'milestone_id', 'project_milestones');
        S::ownedForeign('tasks', 'goal_id', 'goals');
        S::oneOf('tasks', 'status', ['pending', 'in_progress', 'completed', 'cancelled']);
        S::oneOf('tasks', 'priority', ['low', 'medium', 'high', 'urgent']);

        Schema::create('calendar_events', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('project_id')->nullable();
            $t->string('title', 255);
            $t->text('description')->nullable();
            $t->string('location', 255)->nullable();
            $t->timestampTz('starts_at');
            $t->timestampTz('ends_at');
            $t->timestampsTz();
            $t->index(['user_id', 'starts_at']);
        });
        S::ownedForeign('calendar_events', 'project_id', 'projects');
        DB::statement('ALTER TABLE calendar_events ADD CONSTRAINT calendar_events_range_check CHECK (ends_at > starts_at)');
    }

    public function down(): void
    {
        foreach (['calendar_events', 'tasks', 'project_milestones', 'projects', 'goals'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
