<?php

// Verifies dashboard metrics are calculated from records owned by the current workspace.

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class DashboardEndpointTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testNewUserDashboardDoesNotInheritExistingDatabaseRows(): void
    {
        $result = $this->withSession([
            'app_user' => ['sub' => 'unassigned-test-' . bin2hex(random_bytes(12)),
                'email' => 'new-user@example.test', 'name' => 'New user'],
        ])->get('api/v1/dashboard/summary');

        $result->assertStatus(200);
        $body = json_decode($result->getJSON(), true);
        self::assertTrue($body['success']);
        self::assertSame([
            'total_businesses' => 0, 'connected_accounts' => 0, 'last_successful_sync' => null,
            'sync_issues' => 0, 'recent_changes' => 0,
        ], $body['data']['metrics']);
        self::assertSame([], $body['data']['recent_activity']);
    }
}
