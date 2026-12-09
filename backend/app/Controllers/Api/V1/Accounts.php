<?php

// Authorizes Business Profile access separately from sign-in and imports locations into the signed-in workspace.

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\ChangeHistoryModel;
use App\Models\GoogleAccountModel;
use App\Services\BusinessProfileDiscovery;
use App\Services\BusinessProfileImportFailure;
use App\Services\GoogleAuthService;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;
use Throwable;

final class Accounts extends BaseController
{
    public function index(): ResponseInterface
    {
        $accounts = model(GoogleAccountModel::class)
            ->select('id, name, email, status, created_at AS connected_at')
            ->where('owner_sub', $this->owner())->where('status !=', 'revoked')->findAll();

        return $this->response->setJSON(['success' => true, 'data' => $accounts]);
    }

    public function getOAuthUrl(): ResponseInterface
    {
        $auth = new GoogleAuthService();
        if (!$auth->isConfigured()) {
            return $this->response->setStatusCode(503)->setJSON([
                'success' => false, 'message' => 'Google OAuth credentials are not configured.',
            ]);
        }

        $state = bin2hex(random_bytes(32));
        session()->set('oauth_state', ['value' => $state, 'owner' => $this->owner(), 'expires' => time() + 600]);
        return $this->response->setJSON(['success' => true, 'data' => ['url' => $auth->createAuthUrl($state)]]);
    }

    public function oauthRedirect(): ResponseInterface
    {
        $result = $this->getOAuthUrl();
        $body = json_decode($result->getBody(), true);
        return isset($body['data']['url']) ? redirect()->to($body['data']['url']) : $result;
    }

    public function callback(): ResponseInterface
    {
        $pending = session()->get('oauth_state');
        // Consume the connection handshake before verifying the callback and the current workspace.
        session()->remove('oauth_state');
        $state = $this->request->getGet('state');
        $code = $this->request->getGet('code');
        $page = rtrim((string) env('app.frontendUrl', 'http://localhost:8100'), '/') . '/google-accounts';

        if (!is_array($pending) || $pending['owner'] !== $this->owner() || $pending['expires'] < time()
            || !is_string($state) || !hash_equals($pending['value'], $state) || !is_string($code) || $code === '') {
            return redirect()->to($page . '?connection=failed');
        }

        $db = db_connect();
        try {
            $account = (new GoogleAuthService())->handleCallback($code);
            $accounts = model(GoogleAccountModel::class);
            $existing = $accounts->where('owner_sub', $this->owner())
                ->where('google_account_id', $account['google_account_id'])->first();
            $account['owner_sub'] = $this->owner();
            $account['refresh_token'] ??= $existing['refresh_token'] ?? null;
            if (!$account['refresh_token']) {
                throw new RuntimeException('Offline Business Profile access was not granted.');
            }

            $db->transException(true)->transStart();
            if ($existing) {
                if (!$accounts->update($existing['id'], $account)) {
                    throw new RuntimeException('Could not update the connection.');
                }
                $id = (int) $existing['id'];
            } else {
                $id = $accounts->insert($account);
                if (!$id) {
                    throw new RuntimeException('Could not save the connection.');
                }
            }
            $this->auditConnection((int) $id, $existing['status'] ?? null, 'active');
            if (!$db->transComplete()) {
                throw new RuntimeException('Could not commit the connection.');
            }

            return redirect()->to($page . '?connection=success');
        } catch (Throwable) {
            $db->transRollback();
            log_message('warning', 'Business Profile authorization could not be saved.');
            return redirect()->to($page . '?connection=failed');
        }
    }

    public function importLocations(int $id): ResponseInterface
    {
        $accounts = model(GoogleAccountModel::class);
        $account = $accounts->where('owner_sub', $this->owner())->where('status', 'active')->find($id);
        if (!$account) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Active connection not found.']);
        }

        $db = db_connect();
        $auth = new GoogleAuthService();
        try {
            $credentials = [];
            if (strtotime($account['token_expires_at'] ?? '') < time() + 60) {
                $credentials = $auth->refreshAccessToken($account['refresh_token']);
            }
            $token = $auth->decryptToken($credentials['access_token'] ?? $account['access_token']);
            $locations = (new BusinessProfileDiscovery())->locations($token);

            $db->transException(true)->transStart();
            $current = $db->query('SELECT status, access_token FROM google_accounts WHERE id = ? AND owner_sub = ? FOR UPDATE', [$id, $this->owner()])->getRowArray();
            if (!$current || $current['status'] !== 'active' || $current['access_token'] !== $account['access_token']) {
                throw new RuntimeException('The connection changed during import. Try again.');
            }
            if ($credentials && !$accounts->update($id, $credentials)) {
                throw new RuntimeException('Could not save refreshed credentials.');
            }
            $now = date('Y-m-d H:i:s');
            $history = model(ChangeHistoryModel::class);
            foreach ($locations as $location) {
                $businesses = $db->table('businesses');
                $existing = $businesses->where('google_account_id', $id)
                    ->where('google_location_id', $location['google_location_id'])->get()->getRowArray();
                $fields = $location + ['google_account_id' => $id, 'sync_status' => 'synced',
                    'last_sync_at' => $now, 'sync_error' => null, 'updated_at' => $now];
                if ($existing) {
                    $businesses->where('id', $existing['id'])->update($fields);
                    $businessId = (int) $existing['id'];
                } else {
                    $businesses->insert($fields + ['created_at' => $now]);
                    $businessId = (int) $db->insertID();
                }
                if (!$history->record([
                    'google_account_id' => $id, 'business_id' => $businessId,
                    'action_type' => 'google_location_import', 'entity_type' => 'business',
                    'entity_id' => (string) $businessId, 'field_name' => 'profile',
                    'previous_value' => $existing ? json_encode(array_intersect_key($existing, $location), JSON_THROW_ON_ERROR) : null,
                    'new_value' => json_encode($location, JSON_THROW_ON_ERROR), 'status' => 'success',
                ])) {
                    throw new RuntimeException('Could not save the location audit record.');
                }
            }
            if (!$db->transComplete()) {
                throw new RuntimeException('Could not commit the location import.');
            }
            return $this->response->setJSON(['success' => true, 'data' => ['imported' => count($locations)]]);
        } catch (Throwable $error) {
            $db->transRollback();
            log_message('warning', 'Business Profile location import failed.');
            $message = $error instanceof BusinessProfileImportFailure ? $error->getMessage()
                : 'Location import failed. Check the connection and try again.';
            return $this->response->setStatusCode(502)->setJSON(['success' => false, 'message' => $message]);
        }
    }

    public function disconnect(int $id): ResponseInterface
    {
        $accounts = model(GoogleAccountModel::class);
        $account = $accounts->where('owner_sub', $this->owner())->where('status !=', 'revoked')->find($id);
        if (!$account) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Account not found.']);
        }

        $db = db_connect();
        try {
            $db->transException(true)->transStart();
            $db->table('google_accounts')->where('id', $id)->where('owner_sub', $this->owner())->update([
                'status' => 'revoked', 'access_token' => '', 'refresh_token' => null, 'token_expires_at' => null,
            ]);
            $this->auditConnection($id, $account['status'], 'revoked');
            if (!$db->transComplete()) {
                throw new RuntimeException('Could not commit the disconnection.');
            }
        } catch (Throwable) {
            $db->transRollback();
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Could not disconnect the account.']);
        }

        return $this->response->setJSON(['success' => true, 'data' => ['id' => $id]]);
    }

    private function owner(): string
    {
        return session()->get('app_user')['sub'];
    }

    private function auditConnection(int $id, ?string $previous, string $current): void
    {
        $saved = model(ChangeHistoryModel::class)->record([
            'google_account_id' => $id, 'action_type' => 'account_' . match (true) {
                $current === 'revoked' => 'disconnected',
                $previous !== null => 'reconnected',
                default => 'connected',
            },
            'entity_type' => 'account', 'entity_id' => (string) $id, 'field_name' => 'status',
            'previous_value' => $previous, 'new_value' => $current, 'status' => 'success',
        ]);
        if (!$saved) {
            throw new RuntimeException('Could not save the connection audit record.');
        }
    }
}
