<?php

// Allows separate workspaces to authorize the same Google account or location without sharing records.

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class ScopeGoogleAccountsToWorkspaceUsers extends Migration
{
    public function up()
    {
        $this->forge->addColumn('google_accounts', [
            'owner_sub' => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true],
        ]);
        $this->replaceUnique('google_accounts', 'google_account_id', ['owner_sub', 'google_account_id']);
        $this->replaceUnique('businesses', 'google_location_id', ['google_account_id', 'google_location_id']);
    }

    public function down()
    {
        // Restore the old unique constraints before dropping scoped indexes. The DB rejects
        // the rollback if multiple workspaces now share a Google account or location.
        $this->replaceUnique('businesses', ['google_account_id', 'google_location_id'], 'google_location_id');
        $this->replaceUnique('google_accounts', ['owner_sub', 'google_account_id'], 'google_account_id');
        $this->forge->dropColumn('google_accounts', 'owner_sub');
    }

    private function replaceUnique(string $table, string|array $old, string|array $new): void
    {
        $indexes = $this->db->getIndexData($table);
        $this->forge->addUniqueKey($new);
        $this->forge->processIndexes($table);
        foreach ($indexes as $index) {
            if ($index->type === 'UNIQUE' && $index->fields === (array) $old) {
                $this->forge->dropKey($table, $index->name, false);
                break;
            }
        }
    }
}
