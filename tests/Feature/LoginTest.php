<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_a_token_for_valid_username_and_password(): void
    {
        User::factory()->create(['username' => 'demo']);

        $token = $this->postJson('/api/auth/login', ['username' => 'demo', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.user.username', 'demo')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->json('data.token');

        $this->withToken($token)->getJson('/api/reports/venues')->assertOk();
    }

    #[Test]
    public function it_rejects_wrong_credentials(): void
    {
        User::factory()->create(['username' => 'demo']);

        $this->postJson('/api/auth/login', ['username' => 'demo', 'password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('username');

        $this->postJson('/api/auth/login', ['username' => 'nobody', 'password' => 'password'])
            ->assertStatus(422);
    }

    #[Test]
    public function it_requires_username_and_password(): void
    {
        $this->postJson('/api/auth/login', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['username', 'password']);
    }
}
