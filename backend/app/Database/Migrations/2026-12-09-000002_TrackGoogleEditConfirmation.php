<?php

// Adds the expected Google values and confirmation time for new audit entries.

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class TrackGoogleEditConfirmation extends Migration
{
    public function up()
    {
        $this->forge->addColumn('change_history', [
            'google_confirmation' => ['type' => 'TEXT', 'null' => true],
            'confirmed_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('change_history', ['google_confirmation', 'confirmed_at']);
    }
}
