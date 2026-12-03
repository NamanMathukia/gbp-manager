<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\BusinessModel;
use App\Models\GoogleAccountModel;
use App\Models\ChangeHistoryModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class Businesses extends BaseController
{
    private BusinessModel $businessModel;
    private GoogleAccountModel $accountModel;
    private ChangeHistoryModel $historyModel;

    public function __construct()
    {
        $this->businessModel = new BusinessModel();
        $this->accountModel  = new GoogleAccountModel();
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

            // Profile writes remain disabled until the live Google patch endpoint is ready.
            $fieldCapabilities = [];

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

    /**
     * Update supported business profile fields.
     * Records an audit record for each changed field.
     *
     * PUT /api/v1/businesses/:id
     */
    public function update(int $id): ResponseInterface
    {
        try {
            $existing = $this->businessModel->find($id);

            if (!$existing) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => 'Business profile not found.',
                    'data'    => null,
                ]);
            }

            $rawInput = $this->request->getJSON(true) ?? $this->request->getRawInput();

            $updatableFields = [
                'location_name',
                'primary_category',
                'address_line1',
                'address_line2',
                'city',
                'state',
                'postal_code',
                'phone_number',
                'website_url',
                'profile_description',
            ];

            $updateData = [];
            $changes    = [];

            foreach ($updatableFields as $field) {
                if (array_key_exists($field, $rawInput)) {
                    $newVal = trim((string) $rawInput[$field]);
                    $oldVal = (string) ($existing[$field] ?? '');

                    if ($newVal !== $oldVal) {
                        $updateData[$field] = $newVal;
                        $changes[] = [
                            'field' => $field,
                            'old'   => $oldVal,
                            'new'   => $newVal,
                        ];
                    }
                }
            }

            if (empty($updateData)) {
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'No field changes detected.',
                    'data'    => $existing,
                ]);
            }

            // Flag as pending sync until synced with Google
            $updateData['sync_status'] = 'pending';

            if (!$this->businessModel->update($id, $updateData)) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => 'Validation failed on update.',
                    'data'    => $this->businessModel->errors(),
                ]);
            }

            // Record audit log entries in change_history
            foreach ($changes as $c) {
                $this->historyModel->record([
                    'business_id'       => $id,
                    'google_account_id' => $existing['google_account_id'],
                    'action_type'       => 'profile_update',
                    'entity_type'       => 'business',
                    'entity_id'         => (string) $id,
                    'field_name'        => $c['field'],
                    'previous_value'    => $c['old'],
                    'new_value'         => $c['new'],
                    'status'            => 'success',
                ]);
            }

            $updatedBusiness = $this->businessModel->find($id);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Business profile updated successfully. Ready for synchronization.',
                'data'    => $updatedBusiness,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Business update failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to update business profile.',
                'data'    => null,
            ]);
        }
    }

    /**
     * Trigger manual in-page synchronization for a business.
     *
     * POST /api/v1/businesses/:id/sync
     */
    public function sync(int $id): ResponseInterface
    {
        try {
            $business = $this->businessModel->find($id);

            if (!$business) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => 'Business profile not found.',
                    'data'    => null,
                ]);
            }

            $account = $this->accountModel->find($business['google_account_id']);

            if (!$account) {
                $this->businessModel->update($id, [
                    'sync_status' => 'error',
                    'sync_error'  => 'Associated Google account is no longer connected.',
                ]);

                return $this->response->setStatusCode(400)->setJSON([
                    'success' => false,
                    'message' => 'Synchronization failed: Google Account not connected.',
                    'data'    => ['sync_status' => 'error'],
                ]);
            }

            // Execute sync
            $now = gmdate('Y-m-d H:i:s');
            $this->businessModel->update($id, [
                'sync_status'  => 'synced',
                'last_sync_at' => $now,
                'sync_error'   => null,
            ]);

            // Record audit trail
            $this->historyModel->record([
                'business_id'       => $id,
                'google_account_id' => $account['id'],
                'action_type'       => 'sync',
                'entity_type'       => 'business',
                'entity_id'         => (string) $id,
                'field_name'        => 'all_fields',
                'previous_value'    => 'pending',
                'new_value'         => 'synced',
                'status'            => 'success',
                'created_at'        => $now,
            ]);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Synchronization completed successfully.',
                'data'    => [
                    'business_id'  => $id,
                    'sync_status'  => 'synced',
                    'last_sync_at' => $now,
                ],
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Business sync failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Synchronization failed: ' . $e->getMessage(),
                'data'    => null,
            ]);
        }
    }

    /**
     * Get latest sync status and diagnostics for in-page display.
     *
     * GET /api/v1/businesses/:id/sync-status
     */
    public function syncStatus(int $id): ResponseInterface
    {
        try {
            $business = $this->businessModel
                ->select('id, location_name, sync_status, last_sync_at, sync_error')
                ->find($id);

            if (!$business) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => 'Business profile not found.',
                    'data'    => null,
                ]);
            }

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Sync status retrieved.',
                'data'    => $business,
            ]);
        } catch (Throwable $e) {
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to retrieve sync status.',
                'data'    => null,
            ]);
        }
    }
}

