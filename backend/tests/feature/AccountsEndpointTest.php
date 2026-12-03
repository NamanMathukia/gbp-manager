<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature tests for Accounts API endpoints.
 *
 * @internal
 */
final class AccountsEndpointTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /**
     * Test GET /api/v1/accounts returns proper JSON contract and never leaks tokens.
     */
    public function testAccountsListEndpointReturnsCleanJson(): void
    {
        $result = $this->call('GET', 'api/v1/accounts');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $this->assertNotEmpty($json);

        $body = json_decode($json, true);
        $this->assertTrue($body['success']);
        $this->assertIsArray($body['data']);

        // Security check: never expose raw tokens, secret keys, or passwords
        $lower = strtolower($json);
        foreach (['access_token', 'refresh_token', 'client_secret', 'password'] as $sensitive) {
            $this->assertStringNotContainsString(
                '"' . $sensitive . '"',
                $lower,
                "Response JSON must never expose {$sensitive}"
            );
        }
    }

    /**
     * Test GET /api/v1/accounts/oauth-url responds cleanly.
     */
    public function testOAuthUrlEndpointReturnsStructuredResponse(): void
    {
        $result = $this->call('GET', 'api/v1/accounts/oauth-url');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertArrayHasKey('success', $body);
        $this->assertArrayHasKey('message', $body);
        $this->assertArrayHasKey('data', $body);
        $this->assertArrayHasKey('configured', $body['data']);
    }

    /**
     * Test DELETE /api/v1/accounts/:id returns 404 for unknown account ID.
     */
    public function testDeleteNonExistentAccountReturns404(): void
    {
        $result = $this->call('DELETE', 'api/v1/accounts/999999');

        $result->assertStatus(404);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertFalse($body['success']);
        $this->assertSame('Account not found.', $body['message']);
    }
}
