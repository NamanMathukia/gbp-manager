<?php

// Creates the initial business, review, post, and audit tables used by later additive migrations.

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateGbpInitialSchema extends Migration
{
    public function up()
    {
        // -------------------------------------------------------------
        // 1. Table: google_accounts
        // -------------------------------------------------------------
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'google_account_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 128,
                'unique'     => true,
            ],
            'email' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'avatar_url' => [
                'type'       => 'VARCHAR',
                'constraint' => 512,
                'null'       => true,
            ],
            'access_token' => [
                'type' => 'TEXT',
            ],
            'refresh_token' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'token_expires_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'scopes' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['active', 'expired', 'revoked'],
                'default'    => 'active',
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('email');
        $this->forge->createTable('google_accounts', true);

        // -------------------------------------------------------------
        // 2. Table: businesses (Locations)
        // -------------------------------------------------------------
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'google_account_id' => [
                'type'     => 'INT',
                'unsigned' => true,
            ],
            'google_location_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 128,
                'unique'     => true,
            ],
            'location_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'primary_category' => [
                'type'       => 'VARCHAR',
                'constraint' => 128,
                'null'       => true,
            ],
            'address_line1' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'address_line2' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'city' => [
                'type'       => 'VARCHAR',
                'constraint' => 128,
                'null'       => true,
            ],
            'state' => [
                'type'       => 'VARCHAR',
                'constraint' => 128,
                'null'       => true,
            ],
            'postal_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 32,
                'null'       => true,
            ],
            'country' => [
                'type'       => 'VARCHAR',
                'constraint' => 8,
                'null'       => true,
            ],
            'phone_number' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'website_url' => [
                'type'       => 'VARCHAR',
                'constraint' => 512,
                'null'       => true,
            ],
            'regular_hours' => [
                'type' => 'JSON',
                'null' => true,
            ],
            'profile_description' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'sync_status' => [
                'type'       => 'ENUM',
                'constraint' => ['synced', 'pending', 'error'],
                'default'    => 'pending',
            ],
            'last_sync_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'sync_error' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('google_account_id', 'google_accounts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('businesses', true);

        // -------------------------------------------------------------
        // 3. Table: reviews
        // -------------------------------------------------------------
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'business_id' => [
                'type'     => 'INT',
                'unsigned' => true,
            ],
            'google_review_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 128,
                'unique'     => true,
            ],
            'reviewer_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'reviewer_photo_url' => [
                'type'       => 'VARCHAR',
                'constraint' => 512,
                'null'       => true,
            ],
            'star_rating' => [
                'type'       => 'TINYINT',
                'unsigned'   => true,
            ],
            'comment' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'review_created_at' => [
                'type' => 'DATETIME',
            ],
            'reply_comment' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'reply_updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'reply_status' => [
                'type'       => 'ENUM',
                'constraint' => ['unanswered', 'replied', 'failed'],
                'default'    => 'unanswered',
            ],
            // Hard business rule enforcement: true only when star_rating is 4 or 5
            'ai_eligible' => [
                'type'       => 'BOOLEAN',
                'default'    => false,
            ],
            'ai_reply_generated' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'ai_replied_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['business_id', 'star_rating']);
        $this->forge->addForeignKey('business_id', 'businesses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('reviews', true);

        // -------------------------------------------------------------
        // 4. Table: posts
        // -------------------------------------------------------------
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'summary' => [
                'type' => 'TEXT',
            ],
            'call_to_action_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'call_to_action_url' => [
                'type'       => 'VARCHAR',
                'constraint' => 512,
                'null'       => true,
            ],
            'media_type' => [
                'type'       => 'ENUM',
                'constraint' => ['NONE', 'PHOTO', 'VIDEO'],
                'default'    => 'NONE',
            ],
            'media_url' => [
                'type'       => 'VARCHAR',
                'constraint' => 512,
                'null'       => true,
            ],
            'scheduled_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['draft', 'scheduled', 'publishing', 'published', 'failed', 'cancelled'],
                'default'    => 'draft',
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('scheduled_at');
        $this->forge->createTable('posts', true);

        // -------------------------------------------------------------
        // 5. Table: post_destinations (Multi-location junction)
        // -------------------------------------------------------------
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'post_id' => [
                'type'     => 'INT',
                'unsigned' => true,
            ],
            'business_id' => [
                'type'     => 'INT',
                'unsigned' => true,
            ],
            'google_post_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 128,
                'null'       => true,
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['pending', 'published', 'failed'],
                'default'    => 'pending',
            ],
            'error_message' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'published_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['post_id', 'business_id']);
        $this->forge->addForeignKey('post_id', 'posts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('business_id', 'businesses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('post_destinations', true);

        // -------------------------------------------------------------
        // 6. Table: change_history (Audit Trail)
        // -------------------------------------------------------------
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'business_id' => [
                'type'     => 'INT',
                'unsigned' => true,
                'null'     => true,
            ],
            'google_account_id' => [
                'type'     => 'INT',
                'unsigned' => true,
                'null'     => true,
            ],
            'action_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 64, // 'sync', 'profile_update', 'review_reply', 'post_publish'
            ],
            'entity_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 64, // 'business', 'review', 'post', 'account'
            ],
            'entity_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 128,
                'null'       => true,
            ],
            'field_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 128,
                'null'       => true,
            ],
            'previous_value' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'new_value' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['success', 'failed', 'pending'],
                'default'    => 'success',
            ],
            'error_details' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['business_id', 'action_type']);
        $this->forge->addKey('created_at');
        $this->forge->addForeignKey('business_id', 'businesses', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('google_account_id', 'google_accounts', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('change_history', true);
    }

    public function down()
    {
        $this->forge->dropTable('change_history', true);
        $this->forge->dropTable('post_destinations', true);
        $this->forge->dropTable('posts', true);
        $this->forge->dropTable('reviews', true);
        $this->forge->dropTable('businesses', true);
        $this->forge->dropTable('google_accounts', true);
    }
}
