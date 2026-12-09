<?php

namespace App\Services;

use Google\Client;
use RuntimeException;

// Requests the Merchant scope independently and keeps credentials server-side.
final class MerchantCatalog
{
    public const SCOPE = 'https://www.googleapis.com/auth/content';
    private GoogleAuthService $crypto;

    public function __construct(private string $owner)
    {
        $this->crypto = new GoogleAuthService();
    }

    // Merchant consent is independent of Google sign-in and Business Profile consent.
    public function authClient(): Client
    {
        if (!$this->crypto->isConfigured()) throw new RuntimeException('Google OAuth credentials are missing.', 503);
        $client = new Client();
        $client->setClientId((string) env('google.clientId'));
        $client->setClientSecret((string) env('google.clientSecret'));
        $client->setRedirectUri((string) env('google.merchantRedirectUri', 'http://localhost:8090/api/v1/merchant/callback'));
        $client->setScopes([self::SCOPE]);
        $client->setAccessType('offline');
        $client->setPrompt('consent select_account');
        return $client;
    }

    // The signed-in workspace owns this row, regardless of which Google user authorizes Merchant access.
    public function connection(): ?array
    {
        return db_connect()->table('merchant_connections')->where('owner_sub', $this->owner)->get()->getRowArray();
    }

    public function mark(string $status): void
    {
        // A rejected reconnect leaves previously granted permissions in place.
        if (($this->connection()['status'] ?? null) === 'connected') return;
        $this->store(['status' => $status]);
    }

    // Google can return an authorization code even when the requested scope was omitted.
    public function complete(string $code, string $verifier): void
    {
        $token = $this->authClient()->fetchAccessTokenWithAuthCode($code, $verifier);
        if (isset($token['error']) || empty($token['access_token'])) throw new RuntimeException('Google authorization failed.');
        $scopes = preg_split('/\s+/', (string) ($token['scope'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        if (!in_array(self::SCOPE, $scopes, true)) throw new RuntimeException('Merchant permission was declined.', 403);
        if (empty($token['refresh_token'])) throw new RuntimeException('Offline Merchant access was not granted.');
        $this->store([
            'status' => 'connected',
            'access_token' => $this->crypto->encryptToken($token['access_token']),
            'refresh_token' => $this->crypto->encryptToken($token['refresh_token']),
            'token_expires_at' => gmdate('Y-m-d H:i:s', time() + (int) ($token['expires_in'] ?? 3600)),
        ]);
    }

    // Upsert keeps one connection and its latest consent state per workspace.
    private function store(array $data): void
    {
        if (!db_connect()->table('merchant_connections')->upsert(['owner_sub' => $this->owner] + $data)) {
            throw new RuntimeException('Could not save Merchant authorization.');
        }
    }

    // Reuse valid credentials, or refresh server-side before they expire during a request.
    private function token(): string
    {
        $connection = $this->connection();
        if (($connection['status'] ?? '') !== 'connected') throw new RuntimeException('Connect Merchant Center first.', 409);
        if (strtotime($connection['token_expires_at'] . ' UTC') > time() + 60) {
            return $this->crypto->decryptToken($connection['access_token']);
        }
        $token = $this->authClient()->fetchAccessTokenWithRefreshToken($this->crypto->decryptToken($connection['refresh_token']));
        // Revoked access becomes a persistent reconnect prompt on the Products page.
        if (($token['error'] ?? '') === 'invalid_grant') {
            $this->store(['status' => 'expired', 'access_token' => null, 'refresh_token' => null, 'token_expires_at' => null]);
            throw new RuntimeException('Merchant Center access expired. Reconnect to continue.', 409);
        }
        if (empty($token['access_token'])) throw new RuntimeException('Could not refresh Merchant Center access.', 502);
        $data = ['access_token' => $this->crypto->encryptToken($token['access_token']),
            'token_expires_at' => gmdate('Y-m-d H:i:s', time() + (int) ($token['expires_in'] ?? 3600))];
        if (!empty($token['refresh_token'])) $data['refresh_token'] = $this->crypto->encryptToken($token['refresh_token']);
        $this->store($data);
        return $token['access_token'];
    }

    // Restrict bearer-token requests to the Merchant API host and translate upstream errors.
    public function request(string $path, array $query = [], string $method = 'GET', ?array $body = null): array
    {
        $options = [
            'headers' => ['Authorization' => 'Bearer ' . $this->token(), 'Accept' => 'application/json'],
            'query' => $query, 'http_errors' => false, 'allow_redirects' => false, 'connect_timeout' => 5, 'timeout' => 15,
        ];
        if ($body !== null) $options['json'] = $body;
        $response = service('curlrequest')->request($method, 'https://merchantapi.googleapis.com/' . $path, $options);
        $code = $response->getStatusCode();
        if ($code >= 300) {
            $error = json_decode($response->getBody(), true);
            $reasons = array_column($error['error']['details'] ?? [], 'reason');
            $upstreamMessage = (string) ($error['error']['message'] ?? '');
            $message = match (true) {
                $code === 401 && str_contains(strtolower($upstreamMessage), 'is not registered with the merchant account')
                    => 'The Google Cloud project needs Merchant API developer registration before catalogs can load.',
                in_array('SERVICE_DISABLED', $reasons, true) => 'Enable Merchant API in the Google Cloud project for this app.',
                $code === 401 => 'Google denied Merchant API access. Check developer registration or reconnect Merchant Center.',
                $code === 403 => 'Google denied permission for this Merchant Center account or data source.',
                $code === 400 => 'Google rejected the product or data source fields. Check the catalog settings and try again.',
                $code === 404 => 'The Merchant Center resource could not be found.',
                $code === 429 => 'Google is limiting Merchant API requests. Try again shortly.',
                default => 'Google Merchant Center is temporarily unavailable.',
            };
            throw new RuntimeException($message, $code);
        }
        return json_decode($response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    // Discovery walks Google pages lazily and stops when Google has no next token.
    public function pages(string $path, string $key): iterable
    {
        $page = '';
        do {
            $result = $this->request($path, $page === '' ? [] : ['pageToken' => $page]);
            yield from $result[$key] ?? [];
            $next = $result['nextPageToken'] ?? '';
            if ($next === $page) break;
            $page = $next;
        } while ($page !== '');
    }

    // Listing access alone is insufficient. The Merchant account must have an established link to this business group.
    public function isLinked(string $account, array $business): bool
    {
        if (!preg_match('#^accounts/(\d+)$#D', $business['google_parent'] ?? '', $match)) return false;
        foreach ($this->pages('accounts/v1/' . $account . '/services', 'accountServices') as $group) {
            if (isset($group['localListingManagement'])
                && ($group['provider'] ?? '') === 'providers/GOOGLE_BUSINESS_PROFILE'
                && ($group['handshake']['approvalState'] ?? '') === 'ESTABLISHED'
                && (string) ($group['externalAccountId'] ?? '') === $match[1]) return true;
        }
        return false;
    }
}
