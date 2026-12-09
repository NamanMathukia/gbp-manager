<?php

// Adds optional category-specific post content while retaining existing drafts and schedules.

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddPostDetails extends Migration
{
    public function up()
    {
        $this->forge->addColumn('posts', ['post_details' => ['type' => 'TEXT', 'null' => true]]);
    }

    public function down()
    {
        $this->forge->dropColumn('posts', 'post_details');
    }
}
