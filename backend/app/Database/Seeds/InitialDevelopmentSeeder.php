<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class InitialDevelopmentSeeder extends Seeder
{
    public function run()
    {
        // 1. Sample Google Account
        $this->db->table('google_accounts')->insert([
            'google_account_id' => 'google_oauth_demo_109823478912',
            'email'             => 'demo.manager@example.com',
            'name'              => 'Demo Agency Admin',
            'avatar_url'        => 'https://lh3.googleusercontent.com/a/default-user',
            'access_token'      => 'demo_encrypted_access_token_xyz',
            'refresh_token'     => 'demo_encrypted_refresh_token_abc',
            'token_expires_at'  => date('Y-m-d H:i:s', strtotime('+1 hour')),
            'scopes'            => 'https://www.googleapis.com/auth/business.manage',
            'status'            => 'active',
            'created_at'        => date('Y-m-d H:i:s'),
            'updated_at'        => date('Y-m-d H:i:s'),
        ]);

        $accountId = $this->db->insertID();

        // 2. Sample Businesses
        $this->db->table('businesses')->insert([
            'google_account_id'   => $accountId,
            'google_location_id'  => 'locations/118273645281920',
            'location_name'       => 'Downtown Dental Care',
            'primary_category'    => 'Dentist',
            'address_line1'       => '124 Market St, Suite 400',
            'city'                => 'San Francisco',
            'state'               => 'CA',
            'postal_code'         => '94105',
            'country'             => 'US',
            'phone_number'        => '+1-415-555-0199',
            'website_url'         => 'https://downtowndentalcare-demo.com',
            'profile_description' => 'Comprehensive family and cosmetic dentistry in downtown San Francisco.',
            'sync_status'         => 'synced',
            'last_sync_at'        => date('Y-m-d H:i:s', strtotime('-15 minutes')),
            'created_at'          => date('Y-m-d H:i:s'),
            'updated_at'          => date('Y-m-d H:i:s'),
        ]);

        $businessId = $this->db->insertID();

        // 3. Sample Reviews covering all ratings (1 to 5 stars)
        $this->db->table('reviews')->insertBatch([
            [
                'business_id'        => $businessId,
                'google_review_id'   => 'rev_google_901',
                'reviewer_name'      => 'Sarah Jenkins',
                'star_rating'        => 5,
                'comment'            => 'Outstanding service and friendly staff! Highly recommended.',
                'review_created_at'  => date('Y-m-d H:i:s', strtotime('-2 days')),
                'reply_comment'      => 'Thank you so much Sarah! We are thrilled to take care of your smile.',
                'reply_status'       => 'replied',
                'ai_eligible'        => 1, // 5 stars -> AI eligible
                'created_at'         => date('Y-m-d H:i:s'),
                'updated_at'         => date('Y-m-d H:i:s'),
            ],
            [
                'business_id'        => $businessId,
                'google_review_id'   => 'rev_google_902',
                'reviewer_name'      => 'Michael Chang',
                'star_rating'        => 2,
                'comment'            => 'Had to wait 45 minutes past my appointment time.',
                'review_created_at'  => date('Y-m-d H:i:s', strtotime('-1 day')),
                'reply_comment'      => null,
                'reply_status'       => 'unanswered',
                'ai_eligible'        => 0, // 2 stars -> AI strictly forbidden
                'created_at'         => date('Y-m-d H:i:s'),
                'updated_at'         => date('Y-m-d H:i:s'),
            ],
            [
                'business_id'        => $businessId,
                'google_review_id'   => 'rev_google_903',
                'reviewer_name'      => 'David Miller',
                'star_rating'        => 1,
                'comment'            => 'Very rude receptionist and billing issues.',
                'review_created_at'  => date('Y-m-d H:i:s', strtotime('-12 hours')),
                'reply_comment'      => null,
                'reply_status'       => 'unanswered',
                'ai_eligible'        => 0, // 1 star -> AI strictly forbidden
                'created_at'         => date('Y-m-d H:i:s'),
                'updated_at'         => date('Y-m-d H:i:s'),
            ],
            [
                'business_id'        => $businessId,
                'google_review_id'   => 'rev_google_904',
                'reviewer_name'      => 'Emily Watson',
                'star_rating'        => 3,
                'comment'            => 'Treatment was fine but parking was impossible.',
                'review_created_at'  => date('Y-m-d H:i:s', strtotime('-6 hours')),
                'reply_comment'      => null,
                'reply_status'       => 'unanswered',
                'ai_eligible'        => 0, // 3 stars -> AI strictly forbidden
                'created_at'         => date('Y-m-d H:i:s'),
                'updated_at'         => date('Y-m-d H:i:s'),
            ],
            [
                'business_id'        => $businessId,
                'google_review_id'   => 'rev_google_905',
                'reviewer_name'      => 'Alex Rodriguez',
                'star_rating'        => 4,
                'comment'            => 'Great modern clinic and thorough dental cleaning.',
                'review_created_at'  => date('Y-m-d H:i:s', strtotime('-2 hours')),
                'reply_comment'      => null,
                'reply_status'       => 'unanswered',
                'ai_eligible'        => 1, // 4 stars -> AI eligible
                'created_at'         => date('Y-m-d H:i:s'),
                'updated_at'         => date('Y-m-d H:i:s'),
            ],
        ]);

        // 4. Sample Change History Audit
        $this->db->table('change_history')->insertBatch([
            [
                'business_id'       => $businessId,
                'google_account_id' => $accountId,
                'action_type'       => 'sync',
                'entity_type'       => 'business',
                'entity_id'         => (string) $businessId,
                'field_name'        => 'all_fields',
                'previous_value'    => 'Initial sync',
                'new_value'         => 'Google Profile synchronized',
                'status'            => 'success',
                'created_at'        => date('Y-m-d H:i:s', strtotime('-15 minutes')),
            ],
        ]);
    }
}
