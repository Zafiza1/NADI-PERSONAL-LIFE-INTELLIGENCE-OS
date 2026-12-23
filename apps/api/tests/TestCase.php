<?php

namespace Tests;

use App\Modules\Identity\AccountService;
use App\Modules\Identity\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-10 03:00:00'); // Wednesday, 10:00 in Jakarta
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->user = $this->makeUser('budi@example.test');
        $this->actingAs($this->user);
    }

    protected function makeUser(string $email): User
    {
        return app(AccountService::class)->register(['name' => 'Budi', 'email' => $email, 'password' => 'rahasia-sekali']);
    }

    protected function api(string $method, string $path, array $data = [], array $headers = [])
    {
        return $this->json($method, "/api/v1/$path", $data, $headers);
    }

    /** Creates a record through the API and returns its data. */
    protected function make(string $path, array $data): array
    {
        return $this->api('POST', $path, $data)->assertCreated()->json('data');
    }

    protected function account(string $name = 'Kas', int $opening = 0, string $currency = 'IDR'): array
    {
        return $this->make('finance/accounts', ['name' => $name, 'type' => 'cash', 'opening_balance_minor' => $opening, 'currency' => $currency]);
    }

    protected function categoryId(string $name): string
    {
        return collect($this->api('GET', 'finance/categories')->json('data'))->firstWhere('name', $name)['id'];
    }
}
