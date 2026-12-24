<?php

namespace Tests\Feature;

use App\Modules\Notifications\PushSubscription;
use App\Modules\Notifications\ReminderService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\VAPID;
use Psr\Http\Client\ClientInterface;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $keys = VAPID::createVapidKeys();
        config(['nadi.push.public_key' => $keys['publicKey'], 'nadi.push.private_key' => $keys['privateKey'], 'nadi.push.subject' => 'mailto:a@example.com']);
    }

    private function pushService(mixed ...$replies): void
    {
        $stack = HandlerStack::create(new MockHandler($replies));
        $stack->push(Middleware::history($this->sent));
        $this->app->instance(ClientInterface::class, new Client(['handler' => $stack, 'http_errors' => false]));
    }

    private function device(string $path = 'abc', int $status = 201, string $host = 'https://fcm.googleapis.com/fcm/send/')
    {
        return $this->api('POST', 'push/subscriptions', ['endpoint' => $host.$path, 'label' => 'Chrome', 'keys' => [
            'p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
        ]])->assertStatus($status)->json('data');
    }

    /** 10:00 in Jakarta unless moved; each call resolves a fresh service, as each scheduler run does. */
    private function remind(?string $utc = null): void
    {
        if ($utc) {
            $this->travelTo($utc);
        }
        app(ReminderService::class)->run();
    }

    private function log(): array
    {
        return DB::table('notification_log')->pluck('key')->all();
    }

    public function test_events_are_announced_once_and_again_after_rescheduling(): void
    {
        $this->pushService(new Response(201), new Response(201));
        $this->device();
        $this->api('PATCH', 'settings', ['reminder_time' => null])->assertOk();
        $event = $this->make('calendar', ['title' => 'Rapat', 'starts_at' => '2026-06-10T04:00:00Z', 'ends_at' => '2026-06-10T05:00:00Z']);
        $this->remind('2026-06-10 03:44:00');
        $this->assertCount(0, $this->sent);
        $this->remind('2026-06-10 03:45:00');
        $this->remind('2026-06-10 03:46:00');
        $this->assertCount(1, $this->sent);
        $request = $this->sent[0]['request'];
        $this->assertSame('fcm.googleapis.com', $request->getUri()->getHost());
        $this->assertSame('900', $request->getHeaderLine('TTL'));
        $this->assertStringNotContainsString('Rapat', (string) $request->getBody()); // encrypted

        $this->api('PATCH', "calendar/{$event['id']}", ['starts_at' => '2026-06-10T04:30:00Z'])->assertOk();
        $this->remind('2026-06-10 04:20:00');
        $this->assertCount(2, $this->sent);
    }

    public function test_the_daily_summary_follows_the_users_clock(): void
    {
        $this->pushService(new Response(201), new Response(201));
        $this->device();
        $this->make('tasks', ['title' => 'Laporan', 'due_date' => '2026-06-11', 'recurrence' => 'daily']);
        $this->api('PATCH', 'settings', ['reminder_time' => '06:30'])->assertOk();
        $this->remind('2026-06-10 23:29:00'); // 06:29 on the 11th in Jakarta
        $this->assertCount(0, $this->sent);
        $this->remind('2026-06-10 23:30:00');
        $this->remind('2026-06-10 23:31:00');
        $this->assertCount(1, $this->sent);
        $this->assertSame(['digest:2026-06-11'], $this->log());
        $this->remind('2026-06-12 02:31:00'); // server was down until 09:31 on the 12th: too late
        $this->assertCount(1, $this->sent);
        $this->api('PATCH', 'settings', ['reminder_time' => '25:00'])->assertStatus(422);
    }

    public function test_a_quiet_day_sends_nothing(): void
    {
        $this->pushService();
        $this->device();
        $this->remind('2026-06-10 00:00:00');
        $this->assertCount(0, $this->sent);
    }

    public function test_failures_are_retried_and_dead_devices_removed(): void
    {
        $this->pushService(new ConnectException('down', new Request('POST', 'x')), new Response(503), new Response(201), new Response(410));
        $this->device();
        $this->make('tasks', ['title' => 'Laporan', 'due_date' => '2026-06-10']);
        $this->remind('2026-06-10 00:00:00');
        $this->remind('2026-06-10 00:01:00');
        $this->assertSame([], $this->log());
        $this->remind('2026-06-10 00:02:00');
        $this->assertSame(['digest:2026-06-10'], $this->log());
        $this->make('tasks', ['title' => 'Besok', 'due_date' => '2026-06-11']);
        $this->remind('2026-06-11 00:00:00');
        $this->assertCount(4, $this->sent);
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_only_known_push_services_are_accepted(): void
    {
        foreach (['http://fcm.googleapis.com/', 'https://127.0.0.1/', 'https://db:5432/', 'https://fcm.googleapis.com.evil.test/', 'https://evil.test/?fcm.googleapis.com', 'https://fcm.googleapis.com:8443/', 'https://fcm.googleapis.com@evil.test/'] as $host) {
            $this->device('x', 422, $host);
        }
        $this->device('x', 201, 'https://updates.push.services.mozilla.com/wpush/v2/');
        $this->device('x', 201, 'https://web.push.apple.com/');
    }

    public function test_devices_are_private_and_hide_their_secrets(): void
    {
        $this->pushService(new Response(201));
        $mine = $this->device();
        $this->assertSame(['created_at', 'id', 'label'], collect($mine)->keys()->sort()->values()->all());
        $this->api('POST', "push/subscriptions/{$mine['id']}/test")->assertNoContent();
        $this->assertStringNotContainsString('fcm.googleapis', $this->api('GET', 'account/export')->content());
        $sari = $this->makeUser('sari@example.test');
        $this->actingAs($sari);
        $this->api('GET', 'push/subscriptions')->assertJsonCount(0, 'data');
        $this->api('POST', "push/subscriptions/{$mine['id']}/test")->assertNotFound();
        $this->api('DELETE', "push/subscriptions/{$mine['id']}")->assertNotFound();
        // The same browser, now used by someone else, stops receiving the first user's reminders.
        $this->device();
        $this->assertSame([$sari->id], PushSubscription::pluck('user_id')->all());
    }

    public function test_without_keys_the_feature_is_off(): void
    {
        config(['nadi.push.public_key' => null]);
        $this->device('x', 409);
        $this->api('GET', 'push/subscriptions')->assertJsonPath('meta.public_key', null)->assertJsonPath('meta.scheduler_running', false);
        $this->remind();
        $this->api('GET', 'push/subscriptions')->assertJsonPath('meta.scheduler_running', true);
    }
}
