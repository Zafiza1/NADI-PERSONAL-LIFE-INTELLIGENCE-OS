<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_first_user_can_register_then_registration_closes(): void
    {
        $this->app['auth']->guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $new = ['name' => 'Sari', 'email' => 'sari@example.test', 'password' => 'rahasia-sekali', 'password_confirmation' => 'rahasia-sekali'];
        $this->api('POST', 'auth/register', $new)->assertForbidden();

        $this->user->delete();
        $this->api('GET', 'auth/status')->assertJsonPath('data.registration_open', true);
        $this->api('POST', 'auth/register', $new)->assertCreated()
            ->assertJsonPath('data.settings.timezone', 'Asia/Jakarta')->assertJsonPath('data.settings.currency', 'IDR');
        $this->api('GET', 'auth/me')->assertOk()->assertJsonMissingPath('data.password');
        $this->assertStringStartsWith('$2y$', DB::table('users')->value('password'));
    }

    public function test_login_logout_and_guest_access(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->guard('web')->logout();
        $this->api('GET', 'tasks')->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
        $this->api('POST', 'auth/login', ['email' => 'budi@example.test', 'password' => 'salah'])->assertUnprocessable();
        $this->api('POST', 'auth/login', ['email' => 'budi@example.test', 'password' => 'rahasia-sekali'])->assertOk();
        $this->api('GET', 'tasks')->assertOk();
        $this->api('POST', 'auth/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->api('GET', 'tasks')->assertUnauthorized();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->api('POST', 'auth/login', ['email' => 'budi@example.test', 'password' => 'salah'])->assertUnprocessable();
        }
        $this->api('POST', 'auth/login', ['email' => 'budi@example.test', 'password' => 'rahasia-sekali'])->assertTooManyRequests()
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_external_ai_requires_consent(): void
    {
        $this->api('PATCH', 'settings', ['ai_provider' => 'external'])->assertUnprocessable();
        $this->api('PATCH', 'settings', ['ai_provider' => 'external', 'ai_external_consent' => true])->assertOk();
    }

    public function test_export_contains_the_users_data_and_no_secrets(): void
    {
        $other = $this->makeUser('sari@example.test');
        $this->make('memories', ['title' => 'Milik saya']);
        $this->actingAs($other);
        $this->make('memories', ['title' => 'Milik Sari']);
        $this->actingAs($this->user);

        $body = $this->api('GET', 'account/export')->assertOk()->assertHeader('Content-Disposition')->getContent();
        $this->assertStringContainsString('Milik saya', $body);
        $this->assertStringNotContainsString('Milik Sari', $body);
        $this->assertStringNotContainsString('$2y$', $body);
    }

    public function test_deleting_the_account_removes_every_personal_row(): void
    {
        $a = $this->account();
        $goal = $this->make('goals', ['name' => 'Dana darurat']);
        $this->make('finance/transactions', ['type' => 'expense', 'account_id' => $a['id'], 'amount_minor' => 1000, 'date' => '2026-06-10', 'description' => 'x', 'goal_id' => $goal['id']]);
        $this->make('memories', ['title' => 'A', 'tags' => ['b'], 'type' => 'decision']);
        $this->make('captures', ['content' => 'harus beli susu']);

        $this->api('DELETE', 'account', ['password' => 'salah'])->assertUnprocessable();
        $this->api('DELETE', 'account', ['password' => 'rahasia-sekali'])->assertNoContent();

        $tables = DB::select("SELECT table_name FROM information_schema.columns WHERE column_name = 'user_id' AND table_schema = 'public'");
        $this->assertGreaterThan(25, count($tables));
        foreach ($tables as $t) {
            $this->assertSame(0, DB::table($t->table_name)->where('user_id', $this->user->id)->count(), $t->table_name);
        }
    }
}
