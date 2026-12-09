<?php

// Stores one validated rule set per workspace and optional user-confirmed review photo evidence.
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddReviewReplyRules extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'owner_sub' => ['type' => 'VARCHAR', 'constraint' => 128],
            'rules' => ['type' => 'MEDIUMTEXT'],
        ]);
        $this->forge->addKey('owner_sub', true);
        $this->forge->createTable('review_rule_sets');
        $this->forge->addColumn('reviews', ['photo_present' => ['type' => 'TINYINT', 'null' => true]]);

        // Preserve existing fixed templates as review-first rules. Any live delivery needs new consent.
        $byOwner = [];
        foreach ($this->db->table('review_reply_policies')->where('mode', 'template')->get()->getResultArray() as $policy) {
            $rating = (int) $policy['rating'];
            if (!in_array($rating, [4, 5], true) || trim($policy['template'] ?? '') === '') continue;
            $byOwner[$policy['owner_sub']][] = [
                'id' => 'legacy-' . $rating, 'name' => $rating . '-star template', 'ratings' => [$rating],
                'text' => 'any', 'photo' => 'any', 'action' => 'template',
                'template' => $policy['template'], 'automatic_from' => null,
            ];
        }
        foreach ($byOwner as $owner => $rules) {
            $this->db->table('review_rule_sets')->insert(['owner_sub' => $owner, 'rules' => json_encode($rules, JSON_THROW_ON_ERROR)]);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('reviews', 'photo_present');
        $this->forge->dropTable('review_rule_sets');
    }
}
