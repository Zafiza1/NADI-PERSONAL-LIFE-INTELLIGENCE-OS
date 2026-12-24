<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fingerprint of a bank statement line. Unique, so overlapping statements never record a line twice.
        Schema::table('financial_transactions', function (Blueprint $t) {
            $t->char('import_ref', 40)->nullable();
            $t->unique(['user_id', 'import_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('financial_transactions', function (Blueprint $t) {
            $t->dropUnique(['user_id', 'import_ref']);
            $t->dropColumn('import_ref');
        });
    }
};
