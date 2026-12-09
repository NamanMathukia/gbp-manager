<?php

// Pulls Google profiles for opted-in workspaces and reconciles pending profile edits after a successful pull.
namespace App\Commands;

use App\Models\ChangeHistoryModel;
use App\Services\BusinessProfileImportFailure;
use App\Services\LiveBusinessProfile;
use App\Services\BusinessProfileSync;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

final class SyncBusinesses extends BaseCommand
{
    protected $group = 'GBP';
    protected $name = 'gbp:sync';
    protected $description = 'Pull Google updates for workspaces with automatic synchronization enabled.';

    public function run(array $params): int
    {
        $db = db_connect();
        $lock = $db->query("SELECT GET_LOCK('gbp_manager_scheduled_sync', 0) AS acquired")->getRowArray();
        if ((int) ($lock['acquired'] ?? 0) !== 1) {
            return EXIT_SUCCESS;
        }
        $failed = 0;
        try {
            $businesses = $db->table('businesses b')
                ->select('b.*, a.owner_sub')
                ->join('google_accounts a', 'a.id = b.google_account_id')
                ->join('workspace_preferences p', 'p.owner_sub = a.owner_sub')
                ->where('p.auto_sync_enabled', 1)->where('a.status', 'active')
                ->where('TIMESTAMPADD(MINUTE, p.sync_interval_minutes, COALESCE(b.updated_at, b.created_at)) <= UTC_TIMESTAMP()', null, false)
                ->orderBy('b.updated_at')->limit(50)->get()->getResultArray();
            $sync = new BusinessProfileSync();
            foreach ($businesses as $business) {
                try {
                    $google = LiveBusinessProfile::forBusiness($business, $business['owner_sub']);
                    $sync->pull($google, $business, 'scheduled_sync');
                } catch (Throwable $error) {
                    $message = $error instanceof BusinessProfileImportFailure ? $error->getMessage() : 'Scheduled synchronization failed.';
                    $failed++;
                    $db->table('businesses')->where('id', $business['id'])
                        ->update(['sync_status' => 'error', 'sync_error' => $message, 'updated_at' => gmdate('Y-m-d H:i:s')]);
                    if (!model(ChangeHistoryModel::class)->record([
                        'business_id' => $business['id'], 'google_account_id' => $business['google_account_id'],
                        'action_type' => 'scheduled_sync', 'entity_type' => 'business', 'entity_id' => (string) $business['id'],
                        'field_name' => 'profile', 'status' => 'failed', 'error_details' => $message,
                    ])) {
                        CLI::error('Could not record a failed sync for business ' . $business['id'] . '.');
                    }
                }
            }
            CLI::write(sprintf('Checked %d locations. %d failed.', count($businesses), $failed));
            return $failed ? EXIT_ERROR : EXIT_SUCCESS;
        } finally {
            $db->query("SELECT RELEASE_LOCK('gbp_manager_scheduled_sync')");
        }
    }
}
