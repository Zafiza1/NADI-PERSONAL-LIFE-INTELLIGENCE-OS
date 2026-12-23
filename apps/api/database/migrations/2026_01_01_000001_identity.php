<?php

use App\Shared\SchemaHelper as S;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 120);
            $t->string('email')->unique();
            $t->string('password');
            $t->rememberToken();
            $t->timestampsTz();
        });
        Schema::create('user_settings', function (Blueprint $t) {
            $t->foreignUuid('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->string('locale', 10)->default('id-ID');
            $t->string('timezone', 64)->default('Asia/Jakarta');
            $t->char('currency', 3)->default('IDR');
            $t->string('theme', 10)->default('dark');
            $t->unsignedSmallInteger('daily_capacity_minutes')->default(360);
            $t->string('ai_provider', 20)->default('off');
            $t->boolean('ai_external_consent')->default(false);
            $t->timestampTz('onboarded_at')->nullable();
            $t->timestampsTz();
        });
        S::oneOf('user_settings', 'theme', ['dark', 'light', 'system']);
        S::oneOf('user_settings', 'ai_provider', ['off', 'ollama', 'external']);

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignUuid('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
        Schema::create('cache', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->mediumText('value');
            $t->bigInteger('expiration')->index();
        });
        Schema::create('cache_locks', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('owner');
            $t->bigInteger('expiration')->index();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('action', 80);
            $t->string('entity_type', 40)->nullable();
            $t->uuid('entity_id')->nullable();
            $t->jsonb('meta')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestampTz('created_at')->useCurrent();
            $t->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'cache_locks', 'cache', 'sessions', 'user_settings', 'users'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
