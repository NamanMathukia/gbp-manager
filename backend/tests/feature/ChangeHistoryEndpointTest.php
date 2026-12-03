<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature tests for Change History audit trail endpoint.
 *
 * @internal
 */
final class ChangeHistoryEndpointTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /**
     * Test GET /api/v1/change-history returns audit log records.
     */
    public function testListChangeHistoryReturnsRecords(): void
    {
        $result = $this->call('GET', 'api/v1/change-history');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertIsArray($body['data']);
        $this->assertNotEmpty($body['data']);

        $first = $body['data'][0];
        $this->assertArrayHasKey('action_type', $first);
        $this->assertArrayHasKey('entity_type', $first);
        $this->assertArrayHasKey('status', $first);
        $this->assertArrayHasKey('created_at', $first);
    }

    /**
     * Test GET /api/v1/change-history?action_type=sync filters by action.
     */
    public function testFilterChangeHistoryByActionType(): void
    {
        $result = $this->call('GET', 'api/v1/change-history?action_type=sync');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        foreach ($body['data'] as $log) {
            $this->assertSame('sync', $log['action_type']);
        }
    }
}
