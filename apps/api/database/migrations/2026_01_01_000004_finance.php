<?php

use App\Shared\SchemaHelper as S;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Money is always an integer in the currency's minor unit (config/money.php). No floats, no decimals.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_accounts', function (Blueprint $t) {
            S::owned($t);
            $t->string('name', 120);
            $t->string('type', 20);
            $t->char('currency', 3)->default('IDR');
            $t->bigInteger('opening_balance_minor')->default(0);
            $t->timestampTz('archived_at')->nullable();
            $t->timestampsTz();
            $t->unique(['user_id', 'name']);
        });
        S::oneOf('financial_accounts', 'type', ['cash', 'bank', 'ewallet', 'custom']);

        Schema::create('financial_categories', function (Blueprint $t) {
            S::owned($t);
            $t->string('name', 80);
            $t->string('kind', 10);
            $t->timestampsTz();
            $t->unique(['user_id', 'kind', 'name']);
        });
        S::oneOf('financial_categories', 'kind', ['income', 'expense']);

        Schema::create('financial_transactions', function (Blueprint $t) {
            S::owned($t);
            $t->string('type', 10);
            $t->uuid('account_id');
            $t->uuid('to_account_id')->nullable();
            $t->uuid('category_id')->nullable();
            $t->uuid('goal_id')->nullable();
            $t->bigInteger('amount_minor');
            $t->bigInteger('to_amount_minor')->nullable();
            $t->char('currency', 3);
            $t->date('date');
            $t->string('description', 255);
            $t->text('notes')->nullable();
            $t->timestampsTz();
            $t->softDeletesTz();
            $t->index(['user_id', 'date']);
        });
        S::ownedForeign('financial_transactions', 'account_id', 'financial_accounts', 'no action');
        S::ownedForeign('financial_transactions', 'to_account_id', 'financial_accounts', 'no action');
        S::ownedForeign('financial_transactions', 'category_id', 'financial_categories');
        S::ownedForeign('financial_transactions', 'goal_id', 'goals');
        S::oneOf('financial_transactions', 'type', ['income', 'expense', 'transfer']);
        DB::statement("ALTER TABLE financial_transactions ADD CONSTRAINT financial_transactions_shape_check CHECK (
            amount_minor > 0 AND (
                (type = 'transfer' AND to_account_id IS NOT NULL AND to_account_id <> account_id AND to_amount_minor > 0 AND category_id IS NULL)
                OR (type <> 'transfer' AND to_account_id IS NULL AND to_amount_minor IS NULL)))");

        Schema::create('budgets', function (Blueprint $t) {
            S::owned($t);
            $t->uuid('category_id')->nullable();
            $t->date('month');
            $t->bigInteger('amount_minor');
            $t->char('currency', 3);
            $t->timestampsTz();
        });
        S::ownedForeign('budgets', 'category_id', 'financial_categories', 'cascade');
        DB::statement('ALTER TABLE budgets ADD CONSTRAINT budgets_unique UNIQUE NULLS NOT DISTINCT (user_id, month, currency, category_id)');
        DB::statement("ALTER TABLE budgets ADD CONSTRAINT budgets_shape_check CHECK (amount_minor > 0 AND month = date_trunc('month', month::timestamp)::date)");
    }

    public function down(): void
    {
        foreach (['budgets', 'financial_transactions', 'financial_categories', 'financial_accounts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
