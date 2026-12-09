<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Stores Merchant consent separately from login and Business Profile authorization.
final class AddMerchantConnections extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'owner_sub' => ['type' => 'VARCHAR', 'constraint' => 128],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20],
            'access_token' => ['type' => 'TEXT', 'null' => true],
            'refresh_token' => ['type' => 'TEXT', 'null' => true],
            'token_expires_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('owner_sub', true);
        $this->forge->createTable('merchant_connections');
    }

    public function down()
    {
        $this->forge->dropTable('merchant_connections');
    }
}
