<?php

// Keeps the last complete Google profile pull separate from the editable local business summary.
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class StoreBusinessProfileSnapshots extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'business_id' => ['type' => 'INT', 'unsigned' => true],
            'profile' => ['type' => 'MEDIUMTEXT'],
            'captured_at' => ['type' => 'DECIMAL', 'constraint' => '16,6'],
        ]);
        $this->forge->addKey('business_id', true);
        $this->forge->addForeignKey('business_id', 'businesses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('business_profile_snapshots');
    }

    public function down()
    {
        $this->forge->dropTable('business_profile_snapshots');
    }
}
