<?php

namespace App\Modules\Notifications;

use App\Modules\Finance\RecurringTransaction;
use App\Modules\Identity\User;
use App\Modules\Planning\CalendarEvent;
use App\Modules\Tasks\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Runs every minute. Two kinds of message only: one summary a day, and events about to start. */
final class ReminderService
{
    private const HEARTBEAT = 'nadi:reminders:ran_at';

    /** After downtime a morning summary is still useful for a while, but not in the evening. */
    private const DIGEST_WINDOW_HOURS = 3;

    public function __construct(private PushSender $push, private TaskService $tasks) {}

    public static function isRunning(): bool
    {
        return (int) Cache::get(self::HEARTBEAT, 0) > now()->subMinutes(5)->timestamp;
    }

    public function run(): void
    {
        Cache::put(self::HEARTBEAT, now()->timestamp, 3600);
        if (! PushSender::configured()) {
            return;
        }
        DB::table('notification_log')->where('created_at', '<', now()->subDays(30))->delete();
        User::whereIn('id', PushSubscription::query()->select('user_id'))->with('settings')->each(function (User $user) {
            $this->events($user);
            $this->digest($user);
        });
    }

    private function events(User $user): void
    {
        $lead = $user->settings->event_lead_minutes;
        if ($lead === null) {
            return;
        }
        $now = CarbonImmutable::now();
        $events = CalendarEvent::ownedBy($user)->where('starts_at', '>', $now)->where('starts_at', '<=', $now->addMinutes($lead))->orderBy('starts_at')->get();
        foreach ($events as $event) {
            $time = $event->starts_at->tz($user->settings->timezone)->format('H.i');
            // The start time is part of the key: a rescheduled event is announced again.
            $this->once($user, "event:$event->id:{$event->starts_at->timestamp}", (int) $now->diffInSeconds($event->starts_at), $user->settings->push_details
                ? ['title' => $event->title, 'body' => "Mulai pukul $time".($event->location ? " di $event->location" : '').'.', 'url' => "/planning/calendar?open=$event->id"]
                : ['title' => 'Acara segera dimulai', 'body' => "Mulai pukul $time.", 'url' => "/planning/calendar?open=$event->id"]);
        }
    }

    private function digest(User $user): void
    {
        $time = $user->settings->reminder_time;
        if ($time === null) {
            return;
        }
        $today = $user->today();
        $at = $today->setTimeFromTimeString($time);
        $now = CarbonImmutable::now();
        if ($now < $at || $now >= $at->addHours(self::DIGEST_WINDOW_HOURS)) {
            return;
        }
        $date = $today->toDateString();
        $counts = array_filter([
            'tugas untuk hari ini' => $this->tasks->query($user, ['scope' => 'today', 'due_from' => $date])->count(),
            'tugas terlambat' => $this->tasks->query($user, ['scope' => 'overdue'])->count(),
            'acara' => CalendarEvent::between($user, $today, $today->addDay())->count(),
            'transaksi rutin belum dicatat' => RecurringTransaction::ownedBy($user)->where('next_date', '<=', $date)->count(),
        ]);
        // A quiet day is claimed too, so a task added later in the morning does not trigger a message.
        $this->once($user, "digest:$date", 6 * 3600, $counts ? [
            'title' => 'Hari ini di NADI', 'url' => '/',
            'body' => $user->settings->push_details ? implode(', ', array_map(fn ($k, $n) => "$n $k", array_keys($counts), $counts)).'.' : 'Ada yang menunggu Anda hari ini.',
        ] : null);
    }

    /** Claims the key first, so overlapping runs cannot send twice; releases it when a retry could help. */
    private function once(User $user, string $key, int $ttl, ?array $message): void
    {
        $row = ['user_id' => $user->id, 'key' => $key];
        if (! DB::table('notification_log')->insertOrIgnore($row) || ! $message) {
            return;
        }
        if (! $this->push->send($user, $message + ['tag' => $key], $ttl)) {
            DB::table('notification_log')->where($row)->delete();
        }
    }
}
