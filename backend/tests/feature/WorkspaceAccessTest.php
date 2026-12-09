<?php

// Checks session and CSRF protection for routes that read or change workspace state.

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class WorkspaceAccessTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testWorkspaceApisRejectUnregisteredSessions(): void
    {
        foreach (['auth/me', 'dashboard/summary', 'accounts', 'businesses', 'reviews', 'change-history', 'businesses/1/photos', 'review-rules'] as $path) {
            $this->withSession([])->get('api/v1/' . $path)->assertStatus(401);
        }
    }

    public function testSessionReturnsIdentityAndCsrfOnly(): void
    {
        $result = $this->withSession($this->identity())->get('api/v1/auth/me');
        $result->assertStatus(200);
        self::assertSame([
            'email' => 'signed-in@example.test', 'name' => 'Signed-in user', 'csrf' => 'session-specific-csrf',
        ], json_decode($result->getJSON(), true)['data']);
    }

    public function testLogoutAndMutationsRejectMissingCsrf(): void
    {
        foreach (['auth/logout', 'accounts/1/import', 'businesses/1/sync', 'businesses/1/photos'] as $path) {
            $this->withSession($this->identity())->post('api/v1/' . $path)->assertStatus(403);
        }
    }

    public function testBusinessWritesRejectLocationsOutsideTheWorkspace(): void
    {
        $this->withSession($this->identity())->withHeaders(['X-CSRF-Token' => 'session-specific-csrf'])
            ->post('api/v1/businesses/1/sync')->assertStatus(404);
    }

    public function testGoogleSignInRequestsIdentityScopeAndPkce(): void
    {
        $oldId = getenv('google.clientId');
        $oldSecret = getenv('google.clientSecret');
        $environment = $_ENV;
        $server = $_SERVER;
        try {
            putenv('google.clientId=test-client.apps.googleusercontent.com');
            putenv('google.clientSecret=test-placeholder');
            $_ENV['google.clientId'] = $_SERVER['google.clientId'] = 'test-client.apps.googleusercontent.com';
            $_ENV['google.clientSecret'] = $_SERVER['google.clientSecret'] = 'test-placeholder';
            $result = $this->withSession([])->get('api/v1/auth/google');
            $result->assertStatus(302);
            $location = $result->response()->getHeaderLine('Location');
            self::assertSame('accounts.google.com', parse_url($location, PHP_URL_HOST));
            parse_str(parse_url($location, PHP_URL_QUERY), $parameters);
            self::assertSame('S256', $parameters['code_challenge_method']);
            self::assertSame('openid email profile', $parameters['scope']);
            self::assertNotEmpty($parameters['state']);
            self::assertNotEmpty($parameters['nonce']);
        } finally {
            putenv($oldId === false ? 'google.clientId' : 'google.clientId=' . $oldId);
            putenv($oldSecret === false ? 'google.clientSecret' : 'google.clientSecret=' . $oldSecret);
            $_ENV = $environment;
            $_SERVER = $server;
        }
    }

    public function testCallbackRejectsUnboundStateBeforeGoogleExchange(): void
    {
        $this->withSession([])->get('api/v1/auth/google/callback?state=unsolicited&code=example')
            ->assertRedirectTo(rtrim((string) env('app.frontendUrl', 'http://localhost:8100'), '/') . '/login?error=google');
    }

    private function identity(): array
    {
        return ['app_user' => ['sub' => 'signed-in-subject', 'email' => 'signed-in@example.test',
            'name' => 'Signed-in user'], 'app_csrf' => 'session-specific-csrf'];
    }
}
