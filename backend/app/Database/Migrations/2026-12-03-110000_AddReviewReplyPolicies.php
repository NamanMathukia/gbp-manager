<?php

// Stores per-rating reply preferences and the opt-in timestamps used by the review worker.
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddReviewReplyPolicies extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'owner_sub' => ['type' => 'VARCHAR', 'constraint' => 128],
            'rating' => ['type' => 'TINYINT'],
            'mode' => ['type' => 'VARCHAR', 'constraint' => 12],
            'delivery' => ['type' => 'VARCHAR', 'constraint' => 12],
            'template' => ['type' => 'TEXT', 'null' => true],
            'automatic_from' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey(['owner_sub', 'rating'], true);
        $this->forge->createTable('review_reply_policies');
        $this->forge->addColumn('businesses', ['reviews_polled_at' => ['type' => 'DATETIME', 'null' => true]]);
        $this->forge->addColumn('reviews', [
            'auto_reply_attempted_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('businesses', 'reviews_polled_at');
        $this->forge->dropColumn('reviews', 'auto_reply_attempted_at');
        $this->forge->dropTable('review_reply_policies');
    }
}
