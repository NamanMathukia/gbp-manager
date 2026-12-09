<?php

// Lists workspace locations, exposes summary edits, and runs manual profile sync and confirmation checks.

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\BusinessModel;
use App\Models\ChangeHistoryModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;
use App\Services\LiveBusinessProfile;
use App\Services\ProfileEditConfirmation;
use App\Services\BusinessProfileImportFailure;

class Businesses extends BaseController
{
    private BusinessModel $businessModel;
    private ChangeHistoryModel $historyModel;

    public function __construct()
    {
        $this->businessModel = new BusinessModel();
        $this->historyModel  = new ChangeHistoryModel();
    }

    /**
     * List all business locations.
     * Supports ?search=... and ?account_id=...
     *
     * GET /api/v1/businesses
     */
    public function index(): ResponseInterface
    {
        try {
            $search    = $this->request->getGet('search') ?? $this->request->getGet('q');
            $accountId = $this->request->getGet('account_id');

            $builder = $this->businessModel
                ->select('businesses.*, google_accounts.email as account_email, google_accounts.name as account_name')
                ->join('google_accounts', 'google_accounts.id = businesses.google_account_id', 'left')
                ->where('google_accounts.owner_sub', session()->get('app_user')['sub'])
                ->where('google_accounts.status !=', 'revoked');

            if (!empty($search)) {
                $builder->groupStart()
                    ->like('businesses.location_name', $search)
                    ->orLike('businesses.city', $search)
                    ->orLike('businesses.primary_category', $search)
                    ->groupEnd();
            }

            if (!empty($accountId)) {
                $builder->where('businesses.google_account_id', (int) $accountId);
            }

            $businesses = $builder->orderBy('businesses.location_name', 'ASC')->findAll();

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Businesses retrieved successfully.',
                'data'    => $businesses,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Businesses listing failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to retrieve business locations.',
                'data'    => [],
            ]);
        }
    }

    /**
     * Get single business detail with field capabilities.
     *
     * GET /api/v1/businesses/:id
     */
    public function show(int $id): ResponseInterface
    {
        try {
            $business = $this->businessModel
                ->select('businesses.*, google_accounts.email as account_email, google_accounts.status as account_status')
                ->join('google_accounts', 'google_accounts.id = businesses.google_account_id', 'left')
                ->where('google_accounts.owner_sub', session()->get('app_user')['sub'])
                ->where('google_accounts.status !=', 'revoked')
                ->find($id);

            if (!$business) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => 'Business profile not found.',
                    'data'    => null,
                ]);
            }

            // Limit editing to the fields this integration can patch.
            $fieldCapabilities = array_fill_keys(['location_name', 'website_url', 'profile_description', 'phone_number'],
                ['read' => true, 'write' => $business['account_status'] === 'active']);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Business detail retrieved successfully.',
                'data'    => [
                    'business'     => $business,
                    'capabilities' => $fieldCapabilities,
                ],
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Business detail failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to retrieve business detail.',
                'data'    => null,
            ]);
        }
    }

    public function update(int $id): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        $fields = is_array($input) ? array_intersect_key($input, array_flip(['location_name', 'website_url', 'profile_description', 'phone_number'])) : [];
        if (!$fields || count($fields) !== count($input)) {
            return $this->result(422, 'Choose supported profile fields to update.');
        }
        foreach ($fields as $key => $value) {
            $limit = ['location_name' => 255, 'website_url' => 512, 'profile_description' => 750, 'phone_number' => 64][$key];
            if (!is_string($value) || mb_strlen(trim($value)) > $limit
                || ($key === 'location_name' && trim($value) === '')
                || ($key === 'website_url' && trim($value) !== '' && (!filter_var(trim($value), FILTER_VALIDATE_URL)
                    || !in_array(parse_url(trim($value), PHP_URL_SCHEME), ['http', 'https'], true)))) {
                return $this->result(422, 'A profile field has an invalid value.');
            }
            $fields[$key] = trim($value);
        }
        return $this->refresh($id, $fields);
    }

    public function googleUpdates(int $id): ResponseInterface
    {
        $owner = session()->get('app_user')['sub'];
        $business = LiveBusinessProfile::ownedBusiness($id, $owner);
        if (!$business) {
            return $this->result(404, 'Business profile not found.');
        }
        try {
            return $this->result(200, 'Google updates retrieved.', LiveBusinessProfile::forBusiness($business, $owner)->googleUpdates($business));
        } catch (Throwable $error) {
            return $this->result(502, $error instanceof BusinessProfileImportFailure ? $error->getMessage() : 'Google updates are unavailable.');
        }
    }

    public function sync(int $id): ResponseInterface
    {
        return $this->refresh($id);
    }

    public function syncStatus(int $id): ResponseInterface
    {
        $business = LiveBusinessProfile::ownedBusiness($id, session()->get('app_user')['sub']);
        return $business
            ? $this->result(200, 'Sync status retrieved.', array_intersect_key($business, array_flip(['id', 'sync_status', 'last_sync_at', 'sync_error'])))
            : $this->result(404, 'Business profile not found.');
    }

    private function refresh(int $id, array $fields = []): ResponseInterface
    {
        $owner = session()->get('app_user')['sub'];
        $business = LiveBusinessProfile::ownedBusiness($id, $owner);
        if (!$business) {
            return $this->result(404, 'Business profile not found.');
        }
        $db = db_connect();
        $startedTransaction = false;
        $confirmation = new ProfileEditConfirmation();
        $edits = [];
        $recorded = false;
        $submittedAt = null;
        try {
            $google = LiveBusinessProfile::forBusiness($business, $owner);
            // An edit submission and a pull have different meanings for Last successful sync.
            if ($fields) {
                $edits = ProfileEditConfirmation::legacyEdits($fields, $google->editableProfile($business));
                $submittedAt = gmdate('Y-m-d H:i:s');
                $profile = $google->patchLocation($business, $fields,
                    static function () use ($confirmation, $business, $edits, $submittedAt, &$recorded): void {
                        $confirmation->record($business, $edits, $submittedAt);
                        $recorded = true;
                    });
                $db->table('businesses')->where('id', $id)->update($profile + ['updated_at' => gmdate('Y-m-d H:i:s')]);
                return $this->result(200, 'Profile edits submitted to Google. Check Change History for confirmation.',
                    array_replace($business, $profile));
            }
            $profile = $google->location($business);
            $updated = $profile + ['sync_status' => 'synced', 'last_sync_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'sync_error' => null];
            $db->transException(true)->transStart();
            $startedTransaction = true;
            $db->table('businesses')->where('id', $id)->update($updated);
            if (!$this->audit($business, 'profile_synced', $profile, null) || !$db->transComplete()) {
                throw new \RuntimeException('Could not save the profile audit.');
            }
            $startedTransaction = false;
            $confirmation->reconcile($google, $business);
            return $this->result(200, 'Profile synchronized with Google.', array_replace($business, $updated));
        } catch (Throwable $error) {
            if ($startedTransaction) {
                $db->transRollback();
                $db->resetTransStatus();
            }
            $message = $error instanceof BusinessProfileImportFailure ? $error->getMessage()
                : 'The operation could not be confirmed. Sync the profile before retrying an edit.';
            if ($fields) {
                if (!$recorded && $submittedAt !== null) {
                    $confirmation->record($business, $edits, $submittedAt, ProfileEditConfirmation::rejection($error));
                }
            } else {
                $db->table('businesses')->where('id', $id)->update(['sync_status' => 'error', 'sync_error' => $message, 'updated_at' => gmdate('Y-m-d H:i:s')]);
                $this->audit($business, 'profile_synced', [], $message);
            }
            return $this->result(502, $message);
        }
    }

    private function audit(array $business, string $action, array $new, ?string $error): bool
    {
        return $this->historyModel->record([
            'business_id' => $business['id'], 'google_account_id' => $business['google_account_id'],
            'action_type' => $action, 'entity_type' => 'business', 'entity_id' => (string) $business['id'],
            'field_name' => 'profile', 'previous_value' => json_encode(array_intersect_key($business, $new)),
            'new_value' => json_encode($new), 'status' => $error ? 'failed' : 'success', 'error_details' => $error,
        ]);
    }

    private function result(int $status, string $message, ?array $data = null): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['success' => $status < 400, 'message' => $message, 'data' => $data]);
    }
}
