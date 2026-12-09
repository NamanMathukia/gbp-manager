<?php

// Aggregates business, connection, sync, and activity metrics for the signed-in workspace.

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\BusinessModel;
use App\Models\GoogleAccountModel;
use App\Models\ChangeHistoryModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class Dashboard extends BaseController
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
     * Aggregates the 5 mandatory dashboard metrics:
     * 1. Total Businesses
     * 2. Connected Google Accounts
     * 3. Last Successful Sync
     * 4. Sync Issues
     * 5. Recent Changes
     *
     * GET /api/v1/dashboard/summary
     */
    public function summary(): ResponseInterface
    {
        try {
            $owner = session()->get('app_user')['sub'];
            $accounts = model(GoogleAccountModel::class)
                ->select('id, status')->where('owner_sub', $owner)->findAll();
            $historyAccountIds = array_column($accounts, 'id') ?: [0];
            $accountIds = array_column(array_filter($accounts, static fn ($account) => $account['status'] !== 'revoked'), 'id') ?: [0];

            // 1. Total Businesses
            $totalBusinesses = $this->businessModel->whereIn('google_account_id', $accountIds)->countAllResults();

            // 2. Connected Google Accounts (active)
            $connectedAccounts = $this->accountModel
                ->where('owner_sub', $owner)
                ->where('status', 'active')
                ->countAllResults();

            // 3. Last Successful Sync
            $lastSyncRow = $this->businessModel
                ->selectMax('last_sync_at')
                ->whereIn('google_account_id', $accountIds)
                ->where('sync_status', 'synced')
                ->first();
            $lastSuccessfulSync = $lastSyncRow['last_sync_at'] ?? null;

            // 4. Sync Issues
            $syncIssues = $this->businessModel
                ->whereIn('google_account_id', $accountIds)
                ->where('sync_status', 'error')
                ->countAllResults();

            // 5. Recent Changes (total in audit trail)
            $recentChangesCount = $this->historyModel->whereIn('google_account_id', $accountIds)->countAllResults();

            // Recent 5 changes for activity feed
            $recentChanges = $this->historyModel
                ->select('change_history.*, businesses.location_name')
                ->join('businesses', 'businesses.id = change_history.business_id', 'left')
                ->whereIn('change_history.google_account_id', $historyAccountIds)
                ->orderBy('change_history.created_at', 'DESC')
                ->limit(5)
                ->findAll();

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Dashboard summary calculated successfully.',
                'data'    => [
                    'metrics' => [
                        'total_businesses'     => (int) $totalBusinesses,
                        'connected_accounts'   => (int) $connectedAccounts,
                        'last_successful_sync' => $lastSuccessfulSync,
                        'sync_issues'          => (int) $syncIssues,
                        'recent_changes'       => (int) $recentChangesCount,
                    ],
                    'recent_activity' => $recentChanges,
                ],
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Dashboard summary calculation failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to calculate dashboard summary.',
                'data'    => null,
            ]);
        }
    }
}


