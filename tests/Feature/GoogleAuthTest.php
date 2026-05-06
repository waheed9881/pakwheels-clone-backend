<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_login_rejects_malformed_token(): void
    {
        $response = $this->postJson('/api/v1/auth/google', [
            'id_token' => 'not-a-valid-jwt',
        ]);

        $response->assertStatus(422)->assertJsonPath('message', 'Invalid Google token.');
    }

    public function test_google_login_when_not_configured_returns_503(): void
    {
        Config::set('services.google.client_id', '');

        $response = $this->postJson('/api/v1/auth/google', [
            'id_token' => 'not-a-valid-jwt',
        ]);

        $response->assertStatus(503)->assertJsonPath('message', 'Google sign-in is not configured on this server.');
    }
}
