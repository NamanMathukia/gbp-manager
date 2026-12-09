<?php

// Upserts Google reviews and existing replies by location and records the import outcome.
namespace App\Services;

use App\Models\ChangeHistoryModel;
use App\Models\ReviewModel;
use Throwable;

final class ReviewImport
{
    public function import(array $business, string $owner): int
    {
        $db = db_connect();
        $startedTransaction = false;
        $businessId = (int) $business['id'];
        try {
            $reviews = LiveBusinessProfile::forBusiness($business, $owner)->reviews($business);
            $ratings = ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5];
            $db->transException(true)->transStart();
            $startedTransaction = true;
            foreach ($reviews as $review) {
                $rating = $ratings[$review['starRating'] ?? ''] ?? null;
                if (!$rating || empty($review['reviewId']) || empty($review['createTime'])) {
                    throw new \RuntimeException('Google returned an incomplete review.');
                }
                $reply = $review['reviewReply'] ?? [];
                $date = new \DateTimeImmutable($review['createTime']);
                $now = gmdate('Y-m-d H:i:s');
                $data = [
                    'business_id' => $businessId, 'google_review_id' => $review['reviewId'],
                    'reviewer_name' => $review['reviewer']['displayName'] ?? 'Google user',
                    'reviewer_photo_url' => $review['reviewer']['profilePhotoUrl'] ?? null,
                    'star_rating' => $rating, 'comment' => $review['comment'] ?? null,
                    'review_created_at' => gmdate('Y-m-d H:i:s', $date->getTimestamp()),
                    'reply_comment' => $reply['comment'] ?? null,
                    'reply_updated_at' => isset($reply['updateTime']) ? gmdate('Y-m-d H:i:s', strtotime($reply['updateTime'])) : null,
                    'reply_status' => isset($reply['comment']) ? 'replied' : 'unanswered',
                    'ai_eligible' => (int) ReviewModel::isEligibleForAiAutomation($rating), 'updated_at' => $now,
                ];
                $db->table('reviews')->updateFields(array_keys($data))->upsert($data + ['created_at' => $now]);
            }
            if (!model(ChangeHistoryModel::class)->record([
                'business_id' => $businessId, 'google_account_id' => $business['google_account_id'],
                'action_type' => 'reviews_imported', 'entity_type' => 'review', 'entity_id' => (string) $businessId,
                'new_value' => (string) count($reviews), 'status' => 'success',
            ])
                || !$db->transComplete()) {
                throw new \RuntimeException('Review import could not be saved.');
            }
            return count($reviews);
        } catch (Throwable $error) {
            if ($startedTransaction) {
                $db->transRollback();
                $db->resetTransStatus();
            }
            model(ChangeHistoryModel::class)->record([
                'business_id' => $businessId, 'google_account_id' => $business['google_account_id'],
                'action_type' => 'reviews_imported', 'entity_type' => 'review', 'entity_id' => (string) $businessId,
                'status' => 'failed', 'error_details' => 'Google review import failed.',
            ]);
            throw $error;
        }
    }
}
