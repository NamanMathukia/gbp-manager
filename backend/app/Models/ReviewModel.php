<?php

// Persists imported reviews and provides the shared rating guard for automatic reply paths.

namespace App\Models;

use CodeIgniter\Model;

class ReviewModel extends Model
{
    protected $table            = 'reviews';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'business_id',
        'google_review_id',
        'reviewer_name',
        'reviewer_photo_url',
        'star_rating',
        'comment',
        'review_created_at',
        'reply_comment',
        'reply_updated_at',
        'reply_status',
        'ai_eligible',
        'ai_reply_generated',
        'ai_replied_at',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    // Dates
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    // Validation
    protected $validationRules = [
        'business_id'       => 'required|is_natural_no_zero',
        'google_review_id'  => 'required|max_length[128]',
        'star_rating'       => 'required|greater_than_equal_to[1]|less_than_equal_to[5]',
        'review_created_at' => 'required',
        'reply_status'      => 'in_list[unanswered,replied,failed]',
    ];

    protected $validationMessages = [];
    protected $skipValidation     = false;

    /**
     * Mandatory Architectural Rule:
     * AI automated replies are strictly allowed ONLY for 4-star and 5-star reviews.
     * Reviews rated 1, 2, or 3 stars must NEVER be automatically replied to under any condition.
     *
     * @param int $starRating
     * @return bool
     */
    public static function isEligibleForAiAutomation(int $starRating): bool
    {
        return $starRating === 4 || $starRating === 5;
    }
}
