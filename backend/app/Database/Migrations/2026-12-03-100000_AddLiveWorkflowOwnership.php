<?php

// Adds ownership and Google parent resources required by the live publication and sync workflows.
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddLiveWorkflowOwnership extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'owner_sub' => ['type' => 'VARCHAR', 'constraint' => 128],
            'auto_sync_enabled' => ['type' => 'TINYINT', 'default' => 0],
            'sync_interval_minutes' => ['type' => 'INT', 'default' => 60],
        ]);
        $this->forge->addKey('owner_sub', true);
        $this->forge->createTable('workspace_preferences');
        $this->forge->addColumn('businesses', ['google_parent' => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true]]);
        $this->forge->addColumn('posts', ['owner_sub' => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true]]);
        $indexes = $this->db->getIndexData('reviews');
        $this->forge->addUniqueKey(['business_id', 'google_review_id']);
        $this->forge->processIndexes('reviews');
        foreach ($indexes as $index) {
            if ($index->type === 'UNIQUE' && $index->fields === ['google_review_id']) {
                $this->forge->dropKey('reviews', $index->name, false);
            }
        }
    }

    public function down()
    {
        $indexes = $this->db->getIndexData('reviews');
        $this->forge->addUniqueKey('google_review_id');
        $this->forge->processIndexes('reviews');
        foreach ($indexes as $index) {
            if ($index->type === 'UNIQUE' && $index->fields === ['business_id', 'google_review_id']) {
                $this->forge->dropKey('reviews', $index->name, false);
            }
        }
        $this->forge->dropTable('workspace_preferences');
        $this->forge->dropColumn('posts', 'owner_sub');
        $this->forge->dropColumn('businesses', 'google_parent');
    }
}
