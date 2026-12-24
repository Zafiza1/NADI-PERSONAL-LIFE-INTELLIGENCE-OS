<?php

use App\Shared\Recurrence;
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
            $t->unsignedTinyInteger('recurrence_day')->nullable();
            $t->uuid('recurred_from_id')->nullable();
        });
        S::ownedForeign('tasks', 'recurred_from_id', 'tasks');
        S::oneOf('tasks', 'recurrence', Recurrence::FREQUENCIES);
        DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_recurrence_shape_check CHECK (
            recurrence IS NULL OR (due_date IS NOT NULL AND recurrence_day BETWEEN 1 AND 31))');

        Schema::create('recurring_transactions', function (Blueprint $t) {
            S::owned($t);
            $t->string('type', 10);
            $t->uuid('account_id');
            $t->uuid('to_account_id')->nullable();
            $t->uuid('category_id')->nullable();
            $t->uuid('goal_id')->nullable();
            $t->bigInteger('amount_minor');
            $t->bigInteger('to_amount_minor')->nullable();
            $t->char('currency', 3);
            $t->string('description', 255);
            $t->text('notes')->nullable();
            $t->string('frequency', 10);
            $t->unsignedTinyInteger('anchor_day');
            $t->date('next_date');
            $t->timestampsTz();
            $t->index(['user_id', 'next_date']);
        });
        S::ownedForeign('recurring_transactions', 'account_id', 'financial_accounts', 'no action');
        S::ownedForeign('recurring_transactions', 'to_account_id', 'financial_accounts', 'no action');
        S::ownedForeign('recurring_transactions', 'category_id', 'financial_categories');
        S::ownedForeign('recurring_transactions', 'goal_id', 'goals');
        S::oneOf('recurring_transactions', 'type', ['income', 'expense', 'transfer']);
        S::oneOf('recurring_transactions', 'frequency', Recurrence::FREQUENCIES);
        DB::statement("ALTER TABLE recurring_transactions ADD CONSTRAINT recurring_transactions_shape_check CHECK (
            amount_minor > 0 AND anchor_day BETWEEN 1 AND 31 AND (
                (type = 'transfer' AND to_account_id IS NOT NULL AND to_account_id <> account_id AND to_amount_minor > 0 AND category_id IS NULL)
                OR (type <> 'transfer' AND to_account_id IS NULL AND to_amount_minor IS NULL)))");
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_transactions');
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT tasks_recurrence_shape_check');
        Schema::table('tasks', fn (Blueprint $t) => $t->dropColumn(['recurrence', 'recurrence_day', 'recurred_from_id']));
    }
};
