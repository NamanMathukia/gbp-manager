<?php

// Reads workspace-scoped audit records and exposes confirmation status without internal matching data.

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\ChangeHistoryModel;
use App\Services\BusinessProfileSync;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class ChangeHistory extends BaseController
{
    private ChangeHistoryModel $historyModel;

    public function __construct()
    {
        $this->historyModel = new ChangeHistoryModel();
    }

    /**
     * List audit trail logs with filtering.
     *
     * GET /api/v1/change-history
     * Query parameters:
     * - business_id (int, optional)
     * - action_type (string, optional)
     * - status (string, optional: success|failed|pending)
     * - limit (int, optional, default: 50)
     */
    public function index(): ResponseInterface
    {
        return $this->list();
    }

    public function notifications(): ResponseInterface
    {
        return $this->list(BusinessProfileSync::NOTIFICATION);
    }

    private function list(?string $action = null): ResponseInterface
    {
        try {
            $builder = $this->historyModel
                ->select('change_history.*, businesses.location_name')
                ->join('businesses', 'businesses.id = change_history.business_id', 'left')
                ->join('google_accounts', 'google_accounts.id = change_history.google_account_id')
                ->where('google_accounts.owner_sub', session()->get('app_user')['sub']);
            if ($action === BusinessProfileSync::NOTIFICATION) {
                $before = (int) ($this->request->getGet('before_id') ?? 0);
                if ($before > 0) $builder->where('change_history.id <', $before);
            } else {
                $builder->orderBy('change_history.created_at', 'DESC');
            }

            $businessId = $this->request->getGet('business_id');
            if (!empty($businessId)) {
                $builder->where('change_history.business_id', (int) $businessId);
            }

            $actionType = $action ?? $this->request->getGet('action_type');
            if (!empty($actionType)) {
                $builder->where('change_history.action_type', $actionType);
            }

            $status = $this->request->getGet('status');
            if (!empty($status)) {
                $builder->where('change_history.status', $status);
            }

            $limit = (int) ($this->request->getGet('limit') ?? 50);
            if ($limit <= 0 || $limit > 200) {
                $limit = 50;
            }

            $logs = $builder->orderBy('change_history.id', 'DESC')->limit($limit)->findAll();
            foreach ($logs as &$entry) {
                unset($entry['google_confirmation']);
            }
            unset($entry);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Change history audit logs retrieved successfully.',
                'data'    => $logs,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Change history fetch failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to retrieve change history.',
                'data'    => null,
            ]);
        }
    }
}

