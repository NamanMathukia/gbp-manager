<?php

// Creates the application session from Google identity claims. Business Profile permissions use the Accounts controller.

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Google\Client;
use Throwable;

final class Auth extends BaseController
{
    public function start(): ResponseInterface
    {
        $client = $this->client();
        if (!$client->getClientId() || !$client->getClientSecret()) {
            return redirect()->to($this->frontend() . '/login?error=configuration');
        }

        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(48));
        session()->set('google_login', [
            'state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'expires' => time() + 600,
        ]);

        $client->setState($state);
        $client->setPrompt('select_account');

        return redirect()->to($client->createAuthUrl() . '&' . http_build_query([
            'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]))->setHeader('Cache-Control', 'no-store');
    }

    public function callback(): ResponseInterface
    {
        $session = session();
        $pending = $session->get('google_login');
        // OAuth state, nonce, and PKCE verifier are single-use and scoped to this browser session.
        $session->remove('google_login');
        $state = $this->request->getGet('state');
        $code = $this->request->getGet('code');
        $failure = $this->frontend() . '/login?error=google';

        if (!is_array($pending) || $pending['expires'] < time() || !is_string($state)
            || !hash_equals($pending['state'], $state) || !is_string($code) || $code === '') {
            return redirect()->to($failure);
        }

        try {
            $client = $this->client();
            $tokens = $client->fetchAccessTokenWithAuthCode($code, $pending['verifier']);
            $claims = isset($tokens['id_token']) ? $client->verifyIdToken($tokens['id_token']) : false;
            if (!$claims || !in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
                || ($claims['email_verified'] ?? false) !== true
                || !is_string($claims['sub'] ?? null) || $claims['sub'] === ''
                || !is_string($claims['email'] ?? null)
                || !hash_equals($pending['nonce'], (string) ($claims['nonce'] ?? ''))) {
                return redirect()->to($failure);
            }

            // Rotate the session before storing the verified Google subject as the workspace owner.
            $session->regenerate(true);
            $session->remove('oauth_state');
            $session->set('app_user', [
                'sub' => $claims['sub'],
                'email' => $claims['email'],
                'name' => $claims['name'] ?? $claims['email'],
            ]);
            $session->set('app_csrf', bin2hex(random_bytes(32)));

            return redirect()->to($this->frontend() . '/dashboard')->setHeader('Cache-Control', 'no-store');
        } catch (Throwable) {
            log_message('warning', 'Google sign-in failed during token exchange or verification.');
            return redirect()->to($failure);
        }
    }

    public function me(): ResponseInterface
    {
        $user = session()->get('app_user');
        return $this->response->setJSON([
            'success' => true,
            'data' => ['email' => $user['email'], 'name' => $user['name'], 'csrf' => session()->get('app_csrf')],
        ]);
    }

    public function logout(): ResponseInterface
    {
        session()->destroy();
        return $this->response->setStatusCode(204);
    }

    private function client(): Client
    {
        $client = new Client();
        $client->setClientId((string) env('google.clientId', ''));
        $client->setClientSecret((string) env('google.clientSecret', ''));
        $client->setRedirectUri((string) env('google.loginRedirectUri', 'http://localhost:8090/api/v1/auth/google/callback'));
        $client->setScopes(['openid', 'email', 'profile']);
        return $client;
    }

    private function frontend(): string
    {
        return rtrim((string) env('app.frontendUrl', 'http://localhost:8100'), '/');
    }
}
