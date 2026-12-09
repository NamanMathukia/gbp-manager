<?php

// Builds temporary authenticated workspace fixtures and rolls back their database writes after each test.
namespace Tests\Support;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

abstract class WorkspaceFeatureCase extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected BaseConnection $fixtureDb;
    protected string $owner;
    protected int $accountId;
    protected int $businessId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtureDb = db_connect();
        $this->fixtureDb->transBegin();
        $this->owner = 'fixture-' . bin2hex(random_bytes(10));
        $this->fixtureDb->table('google_accounts')->insert([
            'google_account_id' => $this->owner, 'owner_sub' => $this->owner,
            'email' => 'fixture@example.test', 'access_token' => 'test-fixture-no-network', 'status' => 'active',
        ]);
        $this->accountId = (int) $this->fixtureDb->insertID();
        $this->businessId = $this->addBusiness('Test business');
    }

    protected function tearDown(): void
    {
        $this->fixtureDb->transRollback();
        $this->fixtureDb->resetTransStatus();
        parent::tearDown();
    }

    protected function addBusiness(string $name): int
    {
        // Deliberately omit a Google parent and use a non-production identifier.
        $this->fixtureDb->table('businesses')->insert([
            'google_account_id' => $this->accountId, 'google_location_id' => 'local-fixture-' . bin2hex(random_bytes(8)),
            'location_name' => $name, 'sync_status' => 'pending',
        ]);
        return (int) $this->fixtureDb->insertID();
    }

    protected function request(string $method, string $path, array $payload = [], ?string $owner = null): TestResponse
    {
        $csrf = 'csrf-' . $this->owner;
        return $this->withSession([
            'app_user' => ['sub' => $owner ?? $this->owner, 'email' => 'fixture@example.test', 'name' => 'Fixture'],
            'app_csrf' => $csrf,
        ])->withHeaders(['X-CSRF-Token' => $csrf])->withBodyFormat('json')
            ->call($method, 'api/v1/' . $path, $payload);
    }

    protected function data(TestResponse $response, int $status = 200): mixed
    {
        $response->assertStatus($status);
        return json_decode($response->getJSON(), true, flags: JSON_THROW_ON_ERROR)['data'];
    }
}
