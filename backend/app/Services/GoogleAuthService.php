<?php

namespace App\Services;

use Google\Client as GoogleClient;
use Google\Service\Oauth2 as GoogleOauth2Service;
use Exception;
use Throwable;

class GoogleAuthService
{
    private GoogleClient $client;
    private bool $isConfigured = false;

    // Supported Google Business Profile & Identity Scopes
    private array $scopes = [
        'openid',
        'https://www.googleapis.com/auth/userinfo.email',
        'https://www.googleapis.com/auth/userinfo.profile',
        'https://www.googleapis.com/auth/business.manage',
    ];

    public function __construct()
    {
        $this->client = new GoogleClient();
        
        $clientId     = env('google.clientId', '');
        $clientSecret = env('google.clientSecret', '');
        $redirectUri  = env('google.redirectUri', 'http://localhost:8090/api/v1/accounts/callback');

        if (!empty($clientId) && !empty($clientSecret)) {
            $this->client->setClientId($clientId);
            $this->client->setClientSecret($clientSecret);
            $this->client->setRedirectUri($redirectUri);
            $this->client->setAccessType('offline');
            $this->client->setPrompt('consent'); // Enforce refresh token delivery
            $this->client->setIncludeGrantedScopes(false);
            foreach ($this->scopes as $scope) {
                $this->client->addScope($scope);
            }
            $this->isConfigured = true;
        }
    }

    /**
     * Check whether Google OAuth credentials exist in environment.
     */
    public function isConfigured(): bool
    {
        return $this->isConfigured;
    }

    /**
     * Generate the OAuth 2.0 authorization URL.
     */
    public function createAuthUrl(string $state = ''): string
    {
        if (!$this->isConfigured) {
            throw new Exception('Google OAuth client credentials (google.clientId / google.clientSecret) are not configured.');
        }

        if (!empty($state)) {
            $this->client->setState($state);
        }

        return $this->client->createAuthUrl();
    }

    /**
     * Exchange the authorization code for tokens and retrieve profile info.
     *
     * @param string $authCode
     * @return array [ 'account_id' => ..., 'email' => ..., 'name' => ..., 'avatar_url' => ..., 'access_token' => ..., 'refresh_token' => ..., 'expires_in' => ... ]
     */
    public function handleCallback(string $authCode): array
    {
        if (!$this->isConfigured) {
            throw new Exception('Google OAuth credentials not configured.');
        }

        $tokenPayload = $this->client->fetchAccessTokenWithAuthCode($authCode);

        if (isset($tokenPayload['error'])) {
            throw new Exception('Failed to exchange auth code: ' . ($tokenPayload['error_description'] ?? $tokenPayload['error']));
        }

        $grantedScopes = preg_split('/\s+/', (string) ($tokenPayload['scope'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        if (!in_array('https://www.googleapis.com/auth/business.manage', $grantedScopes, true)) {
            throw new Exception('Business Profile permission was not granted.');
        }
        $this->client->setAccessToken($tokenPayload);

        // Fetch user profile
        $oauth2Service = new GoogleOauth2Service($this->client);
        $userInfo      = $oauth2Service->userinfo->get();

        return [
            'google_account_id' => (string) $userInfo->id,
            'email'             => (string) $userInfo->email,
            'name'              => (string) ($userInfo->name ?? ''),
            'avatar_url'        => (string) ($userInfo->picture ?? ''),
            'access_token'      => $this->encryptToken($tokenPayload['access_token']),
            'refresh_token'     => !empty($tokenPayload['refresh_token']) ? $this->encryptToken($tokenPayload['refresh_token']) : null,
            'token_expires_at'  => date('Y-m-d H:i:s', time() + ($tokenPayload['expires_in'] ?? 3600)),
            'scopes'            => json_encode($tokenPayload['scope'] ?? $this->scopes),
            'status'            => 'active',
        ];
    }

    /**
     * Refresh access token using stored refresh token.
     */
    public function refreshAccessToken(string $encryptedRefreshToken): array
    {
        $refreshToken = $this->decryptToken($encryptedRefreshToken);
        $tokenPayload = $this->client->fetchAccessTokenWithRefreshToken($refreshToken);

        if (isset($tokenPayload['error'])) {
            throw new Exception('Failed to refresh token: ' . ($tokenPayload['error_description'] ?? $tokenPayload['error']));
        }

        $refreshed = [
            'access_token' => $this->encryptToken($tokenPayload['access_token']),
            'token_expires_at' => date('Y-m-d H:i:s', time() + ($tokenPayload['expires_in'] ?? 3600)),
        ];
        if (!empty($tokenPayload['refresh_token'])) {
            $refreshed['refresh_token'] = $this->encryptToken($tokenPayload['refresh_token']);
        }
        return $refreshed;
    }

    /**
     * Revoke token with Google.
     */
    public function revokeToken(string $encryptedAccessToken): bool
    {
        try {
            $token = $this->decryptToken($encryptedAccessToken);
            return (bool) $this->client->revokeToken($token);
        } catch (Throwable $e) {
            log_message('error', 'Token revocation error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Encrypt sensitive token before writing to MySQL database.
     */
    public function encryptToken(string $token): string
    {
        return base64_encode(service('encrypter')->encrypt($token));
    }

    public function decryptToken(string $encrypted): string
    {
        $raw = base64_decode($encrypted, true);
        if ($raw === false) {
            throw new Exception('Invalid encrypted token.');
        }
        return service('encrypter')->decrypt($raw);
    }
}

