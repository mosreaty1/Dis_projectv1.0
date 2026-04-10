<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiKeyTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------
    // Health / Readiness
    // -----------------------------------------------------------------------

    public function test_health_endpoint_returns_healthy(): void
    {
        $this->getJson('/health')
            ->assertStatus(200)
            ->assertJsonPath('status', 'healthy');
    }

    public function test_ready_endpoint_returns_ready(): void
    {
        $this->getJson('/ready')
            ->assertStatus(200)
            ->assertJsonPath('status', 'ready');
    }

    // -----------------------------------------------------------------------
    // POST /keys
    // -----------------------------------------------------------------------

    public function test_can_create_api_key(): void
    {
        $response = $this->postJson('/keys', [
            'owner'      => 'user_1',
            'scopes'     => ['read', 'write'],
            'expires_in' => 3600,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.owner', 'user_1')
            ->assertJsonStructure(['data' => ['id', 'key', 'owner', 'scopes', 'expires_at', 'created_at']]);

        $this->assertStringStartsWith('ak_', $response->json('data.key'));
        $this->assertNotNull($response->json('data.expires_at'));
    }

    public function test_can_create_key_without_expiry(): void
    {
        $response = $this->postJson('/keys', ['owner' => 'user_2']);

        $response->assertStatus(201);
        $this->assertNull($response->json('data.expires_at'));
    }

    public function test_create_key_requires_owner(): void
    {
        $this->postJson('/keys', ['scopes' => ['read']])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_create_key_with_empty_body(): void
    {
        $this->postJson('/keys')
            ->assertStatus(422);
    }

    // -----------------------------------------------------------------------
    // POST /keys/verify
    // -----------------------------------------------------------------------

    public function test_can_verify_valid_key(): void
    {
        $raw = $this->postJson('/keys', ['owner' => 'user_1', 'scopes' => ['read']])
            ->json('data.key');

        $this->postJson('/keys/verify', ['key' => $raw])
            ->assertStatus(200)
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.owner', 'user_1');
    }

    public function test_verify_unknown_key_returns_not_found(): void
    {
        $this->postJson('/keys/verify', ['key' => 'ak_notexist'])
            ->assertStatus(200)
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.reason', 'NOT_FOUND');
    }

    public function test_verify_requires_key_field(): void
    {
        $this->postJson('/keys/verify', [])
            ->assertStatus(422);
    }

    public function test_verify_revoked_key_returns_revoked(): void
    {
        $data   = $this->postJson('/keys', ['owner' => 'user_1'])->json('data');
        $this->postJson("/keys/{$data['id']}/revoke");

        $this->postJson('/keys/verify', ['key' => $data['key']])
            ->assertStatus(200)
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.reason', 'REVOKED');
    }

    public function test_verify_expired_key_returns_expired(): void
    {
        $apiKey = ApiKey::create([
            'owner'       => 'user_1',
            'key_hash'    => hash('sha256', 'ak_expiredtest'),
            'scopes_json' => '[]',
            'expires_at'  => now()->subMinute(),
        ]);

        $this->postJson('/keys/verify', ['key' => 'ak_expiredtest'])
            ->assertStatus(200)
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.reason', 'EXPIRED');
    }

    // -----------------------------------------------------------------------
    // POST /keys/{id}/revoke
    // -----------------------------------------------------------------------

    public function test_can_revoke_key(): void
    {
        $id = $this->postJson('/keys', ['owner' => 'user_1'])->json('data.id');

        $this->postJson("/keys/{$id}/revoke")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['id', 'revoked_at']]);
    }

    public function test_revoke_nonexistent_key_returns_404(): void
    {
        $this->postJson('/keys/9999/revoke')
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    public function test_revoking_already_revoked_key_returns_409(): void
    {
        $id = $this->postJson('/keys', ['owner' => 'user_1'])->json('data.id');
        $this->postJson("/keys/{$id}/revoke");

        $this->postJson("/keys/{$id}/revoke")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ALREADY_REVOKED');
    }

    // -----------------------------------------------------------------------
    // Full lifecycle
    // -----------------------------------------------------------------------

    public function test_full_create_verify_revoke_lifecycle(): void
    {
        // 1. Create
        $data   = $this->postJson('/keys', ['owner' => 'user_1', 'scopes' => ['read']])->json('data');
        $rawKey = $data['key'];
        $id     = $data['id'];

        // 2. Verify — valid
        $this->postJson('/keys/verify', ['key' => $rawKey])
            ->assertJsonPath('data.valid', true);

        // 3. Revoke
        $this->postJson("/keys/{$id}/revoke")->assertStatus(200);

        // 4. Verify — revoked
        $this->postJson('/keys/verify', ['key' => $rawKey])
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.reason', 'REVOKED');
    }
}
