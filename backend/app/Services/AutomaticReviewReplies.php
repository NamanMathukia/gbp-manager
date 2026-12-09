<?php

// Imports reviews and publishes eligible replies only after rechecking live consent and duplicate-attempt guards.
namespace App\Services;

use App\Models\ChangeHistoryModel;
use App\Models\ReviewModel;
use RuntimeException;
use Throwable;

final class AutomaticReviewReplies
{
    public function run(string $owner): array
    {
        $result = ['locations' => 0, 'published' => 0, 'failed' => 0];
        if (!ReviewReplyPolicy::permitsLivePublishing($owner)) {
            return $result;
        }

        $db = db_connect();
        $lock = 'gbp_review_reply_worker';
        if ((int) $db->query('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->getRowArray()['acquired'] !== 1) {
            return $result;
        }

        try {
            $policies = new ReviewReplyPolicy();
            $automatic = array_filter(array_map(static fn (int $rating) => $policies->forRating($owner, $rating),
                ReviewReplyPolicy::RATINGS), static fn (array $policy) => $policy['delivery'] === 'automatic' && $policy['automatic_from']);
            if (!$automatic) {
                return $result;
            }

            $locations = $db->table('businesses b')->select('b.*')
                ->join('google_accounts a', 'a.id = b.google_account_id')
                ->where('a.owner_sub', $owner)->where('a.status', 'active')->where('b.google_parent IS NOT NULL')
                ->groupStart()->where('b.reviews_polled_at', null)
                ->orWhere('b.reviews_polled_at <=', gmdate('Y-m-d H:i:s', time() - 900))->groupEnd()
                ->orderBy('b.reviews_polled_at')->limit(10)->get()->getResultArray();

            foreach ($locations as $business) {
                $db->table('businesses')->where('id', $business['id'])->update(['reviews_polled_at' => gmdate('Y-m-d H:i:s')]);
                try {
                    (new ReviewImport())->import($business, $owner);
                    $result['locations']++;
                } catch (Throwable) {
                    $result['failed']++;
                }
            }

            // Restrict each batch to recent, unanswered reviews that arrived after automatic publishing consent.
            foreach ($automatic as $policy) {
                $items = $db->table('reviews r')->select('r.id')
                    ->join('businesses b', 'b.id = r.business_id')->join('google_accounts a', 'a.id = b.google_account_id')
                    ->where('a.owner_sub', $owner)->where('a.status', 'active')
                    ->where('r.star_rating', $policy['rating'])->where('r.reply_status', 'unanswered')
                    ->where('r.auto_reply_attempted_at', null)->where('r.review_created_at >', $policy['automatic_from'])
                    ->where('r.review_created_at >=', gmdate('Y-m-d H:i:s', time() - 30 * 86400))
                    ->orderBy('r.id')->limit(10)->get()->getResultArray();
                foreach ($items as $item) {
                    $outcome = $this->dispatch((int) $item['id'], $owner, $policy);
                    if ($outcome !== null) {
                        $result[$outcome]++;
                    }
                }
            }
            return $result;
        } finally {
            $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function dispatch(int $id, string $owner, array $selected): ?string
    {
        $db = db_connect();
        $lock = 'gbp_review_' . $id;
        if ((int) $db->query('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->getRowArray()['acquired'] !== 1) {
            return null;
        }
        try {
            $reviews = model(ReviewModel::class);
            $review = $reviews->find($id);
            if (!$review || !ReviewModel::isEligibleForAiAutomation((int) $review['star_rating'])
                || $review['reply_status'] !== 'unanswered' || $review['auto_reply_attempted_at'] !== null) {
                return null;
            }
            $business = LiveBusinessProfile::ownedBusiness((int) $review['business_id'], $owner);
            $policies = new ReviewReplyPolicy();
            $policy = $policies->forRating($owner, (int) $review['star_rating']);
            if (!$business || !ReviewReplyPolicy::permitsLivePublishing($owner) || $policy !== $selected) {
                return null;
            }

            // Persist the attempt before contacting Google so ambiguous failures do not trigger duplicate sends.
            $db->table('reviews')->where('id', $id)->where('auto_reply_attempted_at', null)
                ->update(['auto_reply_attempted_at' => gmdate('Y-m-d H:i:s')]);
            if ($db->affectedRows() !== 1) {
                return null;
            }

            $published = null;
            $message = null;
            try {
                $google = LiveBusinessProfile::forBusiness($business, $owner);
                $current = $google->review($business, $review['google_review_id']);
                $expected = $policy['rating'] === 4 ? 'FOUR' : 'FIVE';
                if (!empty($current['reviewReply']['comment']) || ($current['starRating'] ?? '') !== $expected) {
                    throw new RuntimeException('The Google review changed or already has a reply. Reimport before replying.');
                }
                $text = $policy['mode'] === 'template' ? $policy['template']
                    : (new ReviewDraft())->generate($policy['rating'], $current['comment'] ?? '');
                if ($policies->forRating($owner, $policy['rating']) !== $policy
                    || !LiveBusinessProfile::ownedBusiness((int) $review['business_id'], $owner)) {
                    throw new RuntimeException('Reply preferences or account access changed before publication.');
                }
                $reply = $google->reply($business, $review['google_review_id'], $text);
                $published = $reply['comment'] ?? $text;
                $now = gmdate('Y-m-d H:i:s');
                if (!$reviews->update($id, [
                    'reply_comment' => $published, 'reply_status' => 'replied', 'reply_updated_at' => $now,
                    'ai_reply_generated' => (int) ($policy['mode'] === 'ai'),
                    'ai_replied_at' => $policy['mode'] === 'ai' ? $now : null,
                ])) {
                    throw new RuntimeException('Could not save the Google reply locally.');
                }
            } catch (Throwable) {
                $message = 'Automatic reply could not be confirmed. Review the Google profile before replying manually.';
            }

            model(ChangeHistoryModel::class)->record([
                'business_id' => $business['id'], 'google_account_id' => $business['google_account_id'],
                'action_type' => 'review_automatic_' . $policy['mode'], 'entity_type' => 'review',
                'entity_id' => (string) $id, 'new_value' => $published, 'status' => $message ? 'failed' : 'success',
                'error_details' => $message,
            ]);
            return $message ? 'failed' : 'published';
        } finally {
            $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
