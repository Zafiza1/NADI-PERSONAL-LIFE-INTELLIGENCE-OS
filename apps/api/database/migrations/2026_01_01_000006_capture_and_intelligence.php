<?php

use App\Shared\SchemaHelper as S;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('captures', function (Blueprint $t) {
            S::owned($t);
            $t->text('content');
            $t->string('source', 20)->default('text');
            $t->string('status', 20)->default('inbox');
            $t->timestampTz('captured_at');
            $t->timestampsTz();
            $t->index(['user_id', 'status', 'captured_at']);
        });
        S::oneOf('captures', 'status', ['inbox', 'proposed', 'processed', 'dismissed']);
        S::oneOf('captures', 'source', ['text', 'quick', 'offline']);

        Schema::create('ai_conversations', function (Blueprint $t) {
            S::owned($t);
            $t->string('title', 200);
            $t->timestampsTz();
        });
        Schema::create('ai_messages', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('conversation_id');
            $t->string('role', 10);
            $t->text('content');
            $t->jsonb('sources')->nullable();   // which stored records were read
            $t->string('provider', 40)->nullable();
            $t->timestampsTz();
        });
        S::ownedForeign('ai_messages', 'conversation_id', 'ai_conversations', 'cascade');
        S::oneOf('ai_messages', 'role', ['user', 'assistant']);

        Schema::create('ai_action_proposals', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('capture_id')->nullable();
            $t->uuid('message_id')->nullable();
            $t->string('action', 40);
            $t->jsonb('payload');
            $t->string('origin', 10);               // rules | ai
            $t->string('confidence', 10)->default('low');
            $t->jsonb('questions')->nullable();     // what the classifier could not determine
            $t->string('status', 10)->default('pending');
            $t->uuid('result_id')->nullable();
            $t->timestampTz('decided_at')->nullable();
            $t->timestampsTz();
            $t->index(['user_id', 'status']);
        });
        S::ownedForeign('ai_action_proposals', 'capture_id', 'captures', 'cascade');
        S::ownedForeign('ai_action_proposals', 'message_id', 'ai_messages', 'cascade');
        S::ownedForeign('ai_action_proposals', 'result_id', 'life_nodes');
        S::oneOf('ai_action_proposals', 'status', ['pending', 'approved', 'rejected']);
        S::oneOf('ai_action_proposals', 'action', ['create_task', 'create_transaction', 'create_memory', 'create_project']);
        S::oneOf('ai_action_proposals', 'origin', ['rules', 'ai']);
        S::oneOf('ai_action_proposals', 'confidence', ['low', 'medium', 'high']);

        Schema::create('simulation_scenarios', function (Blueprint $t) {
            S::owned($t);
            $t->string('name', 200);
            $t->string('kind', 20);
            $t->jsonb('assumptions');
            $t->jsonb('result');
            $t->timestampsTz();
        });
        S::oneOf('simulation_scenarios', 'kind', ['new_project', 'purchase']);

        Schema::create('sync_operations', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('idempotency_key');
            $t->string('type', 40);
            $t->char('payload_hash', 64);
            $t->jsonb('result');
            $t->timestampsTz();
            $t->unique(['user_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        foreach (['sync_operations', 'simulation_scenarios', 'ai_action_proposals', 'ai_messages', 'ai_conversations', 'captures'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
