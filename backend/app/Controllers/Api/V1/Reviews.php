<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\BusinessModel;
use App\Models\ReviewModel;
use App\Models\ChangeHistoryModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class Reviews extends BaseController
{
    private ReviewModel $reviewModel;
    private BusinessModel $businessModel;
    private ChangeHistoryModel $historyModel;

    public function __construct()
    {
        $this->reviewModel   = new ReviewModel();
        $this->businessModel = new BusinessModel();
        $this->historyModel  = new ChangeHistoryModel();
    }

    /**
     * List customer reviews with filtering.
     *
     * GET /api/v1/reviews
     * Query parameters:
     * - business_id (int, optional)
     * - star_rating (int, optional: 1-5)
     * - reply_status (string, optional: unanswered|replied|failed)
     * - page (int, optional)
     * - per_page (int, optional)
     */
    public function index(): ResponseInterface
    {
        try {
            $builder = $this->reviewModel
                ->select('reviews.*, businesses.location_name, businesses.google_account_id')
                ->join('businesses', 'businesses.id = reviews.business_id', 'left')
                ->join('google_accounts', 'google_accounts.id = businesses.google_account_id')
                ->where('google_accounts.owner_sub', session()->get('app_user')['sub'])
                ->where('google_accounts.status !=', 'revoked')
                ->orderBy('reviews.review_created_at', 'DESC');

            $businessId = $this->request->getGet('business_id');
            if (!empty($businessId)) {
                $builder->where('reviews.business_id', (int) $businessId);
            }

            $starRating = $this->request->getGet('star_rating');
            if (!empty($starRating)) {
                $builder->where('reviews.star_rating', (int) $starRating);
            }

            $replyStatus = $this->request->getGet('reply_status');
            if (!empty($replyStatus)) {
                $builder->where('reviews.reply_status', $replyStatus);
            }

            $reviews = $builder->findAll();

            // Enrich reviews with AI eligibility flag from model
            foreach ($reviews as &$r) {
                $r['ai_eligible'] = ReviewModel::isEligibleForAiAutomation((int) $r['star_rating']);
            }

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Reviews retrieved successfully.',
                'data'    => $reviews,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Reviews fetch failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to retrieve reviews.',
                'data'    => null,
            ]);
        }
    }

    /**
     * Submit a manual reply to a customer review.
     *
     * POST /api/v1/reviews/:id/reply
     * Body: { "reply_comment": "string" }
     */
    public function reply(int $id): ResponseInterface
    {
        try {
            $review = $this->reviewModel->find($id);

            if (!$review) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => 'Review not found.',
                    'data'    => null,
                ]);
            }

            $rawInput = $this->request->getJSON(true) ?? $this->request->getRawInput();
            $replyComment = trim((string) ($rawInput['reply_comment'] ?? ''));

            if (empty($replyComment)) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => 'Reply comment is required and cannot be empty.',
                    'data'    => null,
                ]);
            }

            $now = gmdate('Y-m-d H:i:s');
            $updateData = [
                'reply_comment'    => $replyComment,
                'reply_status'     => 'replied',
                'reply_updated_at' => $now,
            ];

            if (!$this->reviewModel->update($id, $updateData)) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => 'Failed to save review reply.',
                    'data'    => $this->reviewModel->errors(),
                ]);
            }

            // Find business for audit logging
            $business = $this->businessModel->find($review['business_id']);

            $this->historyModel->record([
                'business_id'       => (int) $review['business_id'],
                'google_account_id' => $business ? (int) $business['google_account_id'] : 0,
                'action_type'       => 'review_reply',
                'entity_type'       => 'review',
                'entity_id'         => (string) $id,
                'field_name'        => 'reply_comment',
                'previous_value'    => $review['reply_comment'],
                'new_value'         => $replyComment,
                'status'            => 'success',
                'created_at'        => $now,
            ]);

            $updatedReview = $this->reviewModel->find($id);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Review reply published successfully.',
                'data'    => $updatedReview,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Review reply failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to publish review reply.',
                'data'    => null,
            ]);
        }
    }

    /**
     * Test / Execute AI automated response engine.
     *
     * STRICT ARCHITECTURAL RULE:
     * - AI automated replies are allowed strictly ONLY for 4-star and 5-star reviews.
     * - Reviews rated 1, 2, or 3 stars must NEVER be automatically replied to under any condition.
     *
     * POST /api/v1/reviews/automate-test
     * Body: {
     *   "review_id": int (optional),
     *   "star_rating": int (optional if review_id provided),
     *   "comment": string (optional),
     *   "dry_run": bool (default: true)
     * }
     */
    public function automateTest(): ResponseInterface
    {
        try {
            $rawInput = $this->request->getJSON(true) ?? $this->request->getRawInput();
            $reviewId = isset($rawInput['review_id']) ? (int) $rawInput['review_id'] : null;
            $dryRun   = isset($rawInput['dry_run']) ? (bool) $rawInput['dry_run'] : true;

            $starRating = null;
            $comment    = '';
            $reviewer   = 'Valued Customer';
            $review     = null;

            if ($reviewId) {
                $review = $this->reviewModel->find($reviewId);
                if (!$review) {
                    return $this->response->setStatusCode(404)->setJSON([
                        'success' => false,
                        'message' => 'Review not found.',
                        'data'    => null,
                    ]);
                }
                $starRating = (int) $review['star_rating'];
                $comment    = (string) ($review['comment'] ?? '');
                $reviewer   = (string) ($review['reviewer_name'] ?? 'Valued Customer');
            } else {
                $starRating = isset($rawInput['star_rating']) ? (int) $rawInput['star_rating'] : 0;
                $comment    = (string) ($rawInput['comment'] ?? '');
                $reviewer   = (string) ($rawInput['reviewer_name'] ?? 'Valued Customer');
            }

            // CRITICAL ENFORCEMENT: Check eligibility via ReviewModel
            $isEligible = ReviewModel::isEligibleForAiAutomation($starRating);

            if (!$isEligible) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success'     => false,
                    'eligible'    => false,
                    'star_rating' => $starRating,
                    'message'     => 'AI automation is strictly prohibited for reviews rated 1, 2, or 3 stars. These reviews require dedicated human handling and empathetic escalation.',
                    'data'        => [
                        'star_rating' => $starRating,
                        'rule'        => 'AI automation permitted ONLY for 4-star and 5-star reviews.',
                        'action'      => 'BLOCKED',
                    ],
                ]);
            }

            // For 4- and 5-star reviews: generate positive, tailored AI reply
            $generatedReply = $this->generateAiReply($starRating, $reviewer, $comment);

            // If not in dry_run mode and review_id is provided, persist reply to DB
            if (!$dryRun && $reviewId) {
                $now = gmdate('Y-m-d H:i:s');
                $this->reviewModel->update($reviewId, [
                    'reply_comment'      => $generatedReply,
                    'reply_status'       => 'replied',
                    'reply_updated_at'   => $now,
                    'ai_reply_generated' => 1,
                    'ai_replied_at'      => $now,
                ]);

                $business = $this->businessModel->find($review['business_id']);

                $this->historyModel->record([
                    'business_id'       => (int) $review['business_id'],
                    'google_account_id' => $business ? (int) $business['google_account_id'] : 0,
                    'action_type'       => 'ai_review_reply',
                    'entity_type'       => 'review',
                    'entity_id'         => (string) $reviewId,
                    'field_name'        => 'reply_comment',
                    'previous_value'    => $review['reply_comment'],
                    'new_value'         => $generatedReply,
                    'status'            => 'success',
                    'created_at'        => $now,
                ]);
            }

            return $this->response->setJSON([
                'success'     => true,
                'eligible'    => true,
                'star_rating' => $starRating,
                'dry_run'     => $dryRun,
                'message'     => $dryRun
                    ? 'AI automation test successful (Dry Run: no changes saved or published).'
                    : 'AI automated reply generated and applied successfully.',
                'data'        => [
                    'star_rating'     => $starRating,
                    'reviewer_name'   => $reviewer,
                    'customer_review' => $comment,
                    'generated_reply' => $generatedReply,
                    'dry_run'         => $dryRun,
                    'saved'           => (!$dryRun && $reviewId !== null),
                ],
            ]);
        } catch (Throwable $e) {
            log_message('error', 'AI automation test failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'AI automation failed: ' . $e->getMessage(),
                'data'    => null,
            ]);
        }
    }

    /**
     * Contextual prompt template for positive customer review reply generation.
     */
    private function generateAiReply(int $stars, string $name, string $comment): string
    {
        $templates5Star = [
            "Thank you so much for the glowing 5-star review, {$name}! We are delighted to hear you had an exceptional experience with our team.",
            "We truly appreciate your 5-star feedback, {$name}! Our entire team works hard to deliver top-notch service, and we look forward to welcoming you back.",
            "Thank you, {$name}! Your 5-star recommendation means the world to our team. We look forward to serving you again soon!",
        ];

        $templates4Star = [
            "Thank you for sharing your feedback, {$name}! We're thrilled you had a great experience, and we appreciate your support as we constantly strive for 5-star excellence.",
            "Thanks for the 4-star review, {$name}! We are happy to know you enjoyed our service and look forward to seeing you again soon.",
        ];

        if ($stars === 5) {
            $idx = abs(crc32($name . $comment)) % count($templates5Star);
            return $templates5Star[$idx];
        }

        $idx = abs(crc32($name . $comment)) % count($templates4Star);
        return $templates4Star[$idx];
    }
}

