<?php

// Reads and updates workspace sync preferences. Review reply policies have their own endpoint.
namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

final class Settings extends BaseController
{
    public function index(): ResponseInterface
    {
        $stored = db_connect()->table('workspace_preferences')->where('owner_sub', $this->owner())->get()->getRowArray();
        return $this->response->setJSON(['success' => true, 'data' => [
            'ai_dry_run' => true, 'ai_allowed_ratings' => [4, 5],
            'auto_sync_enabled' => (bool) ($stored['auto_sync_enabled'] ?? false),
            'sync_interval_minutes' => (int) ($stored['sync_interval_minutes'] ?? 60),
        ]]);
    }

    public function update(): ResponseInterface
    {
        $input = $this->request->getJSON(true);
        if (!is_array($input) || array_diff(array_keys($input), ['auto_sync_enabled', 'sync_interval_minutes'])
            || !is_bool($input['auto_sync_enabled'] ?? null)
            || !in_array($input['sync_interval_minutes'] ?? null, [15, 30, 60, 120, 360, 1440], true)) {
            return $this->response->setStatusCode(422)->setJSON(['success' => false, 'message' => 'Choose a valid synchronization schedule. Review automation stays in dry-run mode.']);
        }
        db_connect()->table('workspace_preferences')->upsert([
            'owner_sub' => $this->owner(),
            'auto_sync_enabled' => (int) $input['auto_sync_enabled'],
            'sync_interval_minutes' => $input['sync_interval_minutes'],
        ]);
        return $this->index();
    }

    private function owner(): string
    {
        return session()->get('app_user')['sub'];
    }
}
