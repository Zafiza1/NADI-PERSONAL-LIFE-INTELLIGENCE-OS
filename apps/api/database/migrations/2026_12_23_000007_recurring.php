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
        Schema::table('tasks', function (Blueprint $t) {
            $t->string('recurrence', 10)->nullable();
            $t->unsignedTinyInteger('recurrence_day')->nullable(); // intended day of month
            $t->uuid('recurs_from_id')->nullable()->unique();       // one successor at most
        });
        S::ownedForeign('tasks', 'recurs_from_id', 'tasks');
        S::oneOf('tasks', 'recurrence', ['daily', 'weekly', 'monthly', 'yearly']);
        DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_recurrence_due_check CHECK (recurrence IS NULL OR (due_date IS NOT NULL AND recurrence_day IS NOT NULL))');

        // A plan, not money: it touches no balance until the user records an occurrence.
        Schema::create('recurring_transactions', function (Blueprint $t) {
            S::owned($t);
            $t->string('type', 10);
            $t->uuid('account_id');
            $t->uuid('to_account_id')->nullable();
            $t->uuid('category_id')->nullable();
            $t->uuid('goal_id')->nullable();
            $t->bigInteger('amount_minor');
            $t->char('currency', 3);
            $t->string('description', 255);
            $t->string('frequency', 10);
            $t->unsignedTinyInteger('day');
            $t->date('next_date');
            $t->timestampsTz();
            $t->index(['user_id', 'next_date']);
        });
        S::ownedForeign('recurring_transactions', 'account_id', 'financial_accounts', 'cascade');
        S::ownedForeign('recurring_transactions', 'to_account_id', 'financial_accounts', 'cascade');
        S::ownedForeign('recurring_transactions', 'category_id', 'financial_categories');
        S::ownedForeign('recurring_transactions', 'goal_id', 'goals');
        S::oneOf('recurring_transactions', 'type', ['income', 'expense', 'transfer']);
        S::oneOf('recurring_transactions', 'frequency', ['daily', 'weekly', 'monthly', 'yearly']);
        DB::statement('ALTER TABLE recurring_transactions ADD CONSTRAINT recurring_transactions_amount_check CHECK (amount_minor > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_transactions');
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT tasks_recurrence_due_check, DROP CONSTRAINT tasks_recurrence_check, DROP CONSTRAINT tasks_recurs_from_id_owned_fk');
        Schema::table('tasks', fn (Blueprint $t) => $t->dropColumn(['recurrence', 'recurrence_day', 'recurs_from_id']));
    }
};
