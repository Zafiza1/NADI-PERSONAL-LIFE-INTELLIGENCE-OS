<?php

use App\Shared\SchemaHelper as S;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_settings', function (Blueprint $t) {
            $t->string('reminder_time', 5)->nullable()->default('07:00'); // null: no daily summary
            $t->unsignedSmallInteger('event_lead_minutes')->nullable()->default(15); // null: no event reminders
            $t->boolean('push_details')->default(true);
        });
        // One row per browser that agreed to receive notifications.
        Schema::create('push_subscriptions', function (Blueprint $t) {
            S::owned($t);
            $t->text('endpoint');
            $t->char('endpoint_hash', 64)->unique();
            $t->text('p256dh'); // encrypted
            $t->text('auth');   // encrypted
            $t->string('label', 80);
            $t->timestampsTz();
        });
        // What was already sent, so a reminder arrives once however often the scheduler runs.
        Schema::create('notification_log', function (Blueprint $t) {
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->string('key', 120);
            $t->timestampTz('created_at')->useCurrent()->index();
            $t->primary(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_log');
        Schema::dropIfExists('push_subscriptions');
        Schema::table('user_settings', fn (Blueprint $t) => $t->dropColumn(['reminder_time', 'event_lead_minutes', 'push_details']));
    }
};
