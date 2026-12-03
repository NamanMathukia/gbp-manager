<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature tests for Settings API endpoint.
 *
 * @internal
 */
final class SettingsEndpointTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /**
     * Test GET /api/v1/settings returns app configuration.
     */
    public function testGetSettingsReturnsConfig(): void
    {
        $result = $this->call('GET', 'api/v1/settings');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertArrayHasKey('ai_dry_run', $body['data']);
        $this->assertArrayHasKey('ai_allowed_ratings', $body['data']);
        $this->assertSame([4, 5], $body['data']['ai_allowed_ratings']);
    }

    /**
     * Test PUT /api/v1/settings updates safe configuration.
     */
    public function testUpdateSettingsUpdatesDryRunAndInterval(): void
    {
        $payload = [
            'ai_dry_run'            => false,
            'sync_interval_minutes' => 120,
        ];

        $result = $this->withBody(json_encode($payload))
            ->call('PUT', 'api/v1/settings');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertFalse($body['data']['ai_dry_run']);
        $this->assertSame(120, $body['data']['sync_interval_minutes']);
    }

    /**
     * Test PUT /api/v1/settings REJECTS attempt to allow 1, 2, or 3 star ratings for AI.
     */
    public function testUpdateSettingsRejectsLowRatingInAiAutomation(): void
    {
        $illegalPayload = [
            'ai_allowed_ratings' => [1, 2, 3, 4, 5],
        ];

        $result = $this->withBody(json_encode($illegalPayload))
            ->call('PUT', 'api/v1/settings');

        $result->assertStatus(422);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertFalse($body['success']);
        $this->assertStringContainsString('strictly prohibited', $body['message']);
    }
}
