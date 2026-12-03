<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature tests for Businesses API endpoints and in-page synchronization.
 *
 * @internal
 */
final class BusinessesEndpointTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /**
     * Test GET /api/v1/businesses returns array of profiles.
     */
    public function testListBusinessesReturnsSuccessfulJson(): void
    {
        $result = $this->call('GET', 'api/v1/businesses');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertIsArray($body['data']);
        $this->assertNotEmpty($body['data']);
        $this->assertNotEmpty($body['data'][0]['location_name']);
    }

    /**
     * Test GET /api/v1/businesses/:id returns location detail and field capabilities.
     */
    public function testGetBusinessDetailIncludesCapabilities(): void
    {
        $result = $this->call('GET', 'api/v1/businesses/1');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertArrayHasKey('business', $body['data']);
        $this->assertArrayHasKey('capabilities', $body['data']);

        // Check field capabilities
        $capabilities = $body['data']['capabilities'];
        $this->assertTrue($capabilities['location_name']['write']);
        $this->assertFalse($capabilities['google_location_id']['write'], 'Google Location ID must be read-only');
    }

    /**
     * Test PUT /api/v1/businesses/:id updates supported profile fields.
     */
    public function testUpdateBusinessProfileFields(): void
    {
        $randomSuffix = (string) rand(1000, 9999);
        $testName     = 'Downtown Dental Care ' . $randomSuffix;
        $testPhone    = '+1-415-555-' . $randomSuffix;

        $updatePayload = [
            'location_name' => $testName,
            'phone_number'  => $testPhone,
        ];

        $result = $this->withBody(json_encode($updatePayload))
            ->call('PUT', 'api/v1/businesses/1');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertSame($testName, $body['data']['location_name']);
        $this->assertSame($testPhone, $body['data']['phone_number']);
        $this->assertSame('pending', $body['data']['sync_status'], 'Edited profile should be marked pending sync');
    }

    /**
     * Test POST /api/v1/businesses/:id/sync triggers in-page synchronization.
     */
    public function testTriggerInPageSynchronization(): void
    {
        $result = $this->call('POST', 'api/v1/businesses/1/sync');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertSame('synced', $body['data']['sync_status']);
        $this->assertNotEmpty($body['data']['last_sync_at']);
    }

    /**
     * Test unknown business ID returns 404.
     */
    public function testUnknownBusinessReturns404(): void
    {
        $result = $this->call('GET', 'api/v1/businesses/999999');

        $result->assertStatus(404);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertFalse($body['success']);
        $this->assertSame('Business profile not found.', $body['message']);
    }
}
