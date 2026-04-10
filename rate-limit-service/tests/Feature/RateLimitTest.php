<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitTest extends TestCase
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
    // POST /ratelimit/check
    // -----------------------------------------------------------------------

    public function test_check_requires_identity(): void
    {
        $this->postJson('/ratelimit/check', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_first_request_is_allowed(): void
    {
        $response = $this->postJson('/ratelimit/check', ['identity' => 'user_1']);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.allowed', true)
            ->assertJsonPath('data.identity', 'user_1')
            ->assertJsonStructure(['data' => ['allowed', 'count', 'limit', 'remaining', 'reset_at']]);
    }

    public function test_response_has_correct_structure(): void
    {
        $data = $this->postJson('/ratelimit/check', ['identity' => 'user_1'])
            ->json('data');

        $this->assertIsInt($data['count']);
        $this->assertIsInt($data['limit']);
        $this->assertIsInt($data['remaining']);
        $this->assertNotEmpty($data['reset_at']);
    }

    public function test_counter_increments_on_repeated_calls(): void
    {
        $this->postJson('/ratelimit/check', ['identity' => 'user_1']);
        $this->postJson('/ratelimit/check', ['identity' => 'user_1']);
        $response = $this->postJson('/ratelimit/check', ['identity' => 'user_1']);

        $response->assertStatus(200)
            ->assertJsonPath('data.count', 3);
    }

    public function test_request_blocked_when_limit_exceeded(): void
    {
        // DEFAULT_RATE_LIMIT is set to 5 in phpunit.xml
        $identity = 'user_throttle';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/ratelimit/check', ['identity' => $identity])
                ->assertStatus(200)
                ->assertJsonPath('data.allowed', true);
        }

        // 6th request must be denied
        $this->postJson('/ratelimit/check', ['identity' => $identity])
            ->assertStatus(429)
            ->assertJsonPath('data.allowed', false)
            ->assertJsonPath('data.remaining', 0);
    }

    public function test_different_identities_have_independent_counters(): void
    {
        $this->postJson('/ratelimit/check', ['identity' => 'user_A']);
        $this->postJson('/ratelimit/check', ['identity' => 'user_A']);

        // user_B should start fresh at count=1
        $response = $this->postJson('/ratelimit/check', ['identity' => 'user_B']);
        $response->assertJsonPath('data.count', 1);
    }

    public function test_endpoint_field_is_optional(): void
    {
        $this->postJson('/ratelimit/check', [
            'identity' => 'user_1',
            'endpoint' => '/files/upload',
        ])->assertStatus(200);
    }

    // -----------------------------------------------------------------------
    // POST /ratelimit/limits
    // -----------------------------------------------------------------------

    public function test_can_set_custom_limit(): void
    {
        $this->postJson('/ratelimit/limits', [
            'identity'         => 'vip_user',
            'limit_per_minute' => 1000,
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.limit_per_minute', 1000);
    }

    public function test_set_limit_validates_required_fields(): void
    {
        $this->postJson('/ratelimit/limits', ['identity' => 'vip_user'])
            ->assertStatus(422);

        $this->postJson('/ratelimit/limits', ['limit_per_minute' => 100])
            ->assertStatus(422);
    }

    public function test_custom_limit_is_enforced(): void
    {
        // Set a very low limit of 2
        $this->postJson('/ratelimit/limits', [
            'identity'         => 'low_limit_user',
            'limit_per_minute' => 2,
        ]);

        $this->postJson('/ratelimit/check', ['identity' => 'low_limit_user'])->assertStatus(200);
        $this->postJson('/ratelimit/check', ['identity' => 'low_limit_user'])->assertStatus(200);

        // 3rd must be blocked
        $this->postJson('/ratelimit/check', ['identity' => 'low_limit_user'])
            ->assertStatus(429)
            ->assertJsonPath('data.allowed', false);
    }

    // -----------------------------------------------------------------------
    // GET /ratelimit/limits/{identity}
    // -----------------------------------------------------------------------

    public function test_can_get_default_limit_for_unknown_identity(): void
    {
        $this->getJson('/ratelimit/limits/unknown_user')
            ->assertStatus(200)
            ->assertJsonPath('data.custom', false);
    }

    public function test_can_get_custom_limit_for_known_identity(): void
    {
        $this->postJson('/ratelimit/limits', [
            'identity'         => 'power_user',
            'limit_per_minute' => 500,
        ]);

        $this->getJson('/ratelimit/limits/power_user')
            ->assertStatus(200)
            ->assertJsonPath('data.limit_per_minute', 500)
            ->assertJsonPath('data.custom', true);
    }
}
