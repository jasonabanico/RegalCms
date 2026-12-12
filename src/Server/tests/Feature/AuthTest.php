<?php

namespace Tests\Feature;

use App\Auth\JwtTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_returns_a_token_for_the_new_user(): void
    {
        $response = $this->postJson('/api/auth/register', ['email' => 'new@example.com', 'password' => 'Passw0rd!'])
            ->assertOk()
            ->assertJsonPath('email', 'new@example.com');

        $this->assertNotNull(app(JwtTokens::class)->userId($response->json('token')));
    }

    public function test_register_rejects_weak_passwords_with_a_flat_error_object(): void
    {
        $this->postJson('/api/auth/register', ['email' => 'new@example.com', 'password' => 'short'])
            ->assertStatus(400)
            ->assertJsonStructure(['password']);
    }

    public function test_login_checks_the_password(): void
    {
        $this->postJson('/api/auth/register', ['email' => 'me@example.com', 'password' => 'Passw0rd!'])->assertOk();

        $this->postJson('/api/auth/login', ['email' => 'me@example.com', 'password' => 'wrong'])
            ->assertStatus(401)
            ->assertJsonPath('error', 'Invalid email or password.');

        $this->postJson('/api/auth/login', ['email' => 'me@example.com', 'password' => 'Passw0rd!'])
            ->assertOk()
            ->assertJsonStructure(['token', 'email']);
    }

    public function test_a_tampered_token_is_not_accepted(): void
    {
        $token = $this->postJson('/api/auth/register', ['email' => 'me@example.com', 'password' => 'Passw0rd!'])->json('token');

        $this->assertNull(app(JwtTokens::class)->userId($token.'x'));
    }
}
