<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\BusinessModel;
use App\Models\ReviewModel;
use App\Models\ChangeHistoryModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;
use App\Services\LiveBusinessProfile;
use App\Services\ReviewDraft;
use App\Services\BusinessProfileImportFailure;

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

    public function import(int $businessId): ResponseInterface
    {
        $owner = session()->get('app_user')['sub'];
        $business = LiveBusinessProfile::ownedBusiness($businessId, $owner);
        if (!$business) {
            return $this->result(404, 'Business profile not found.');
        }

        $db = db_connect();
        $startedTransaction = false;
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
            if (!$this->audit($business, 'reviews_imported', (string) $businessId, null, (string) count($reviews))
                || !$db->transComplete()) {
                throw new \RuntimeException('Review import could not be saved.');
            }
            return $this->result(200, 'Reviews imported.', ['imported' => count($reviews)]);
        } catch (Throwable $error) {
            if ($startedTransaction) {
                $db->transRollback();
                $db->resetTransStatus();
            }
            $message = $this->message($error);
            $this->audit($business, 'reviews_imported', (string) $businessId, null, null, $message);
            return $this->result(502, $message);
        }
    }

    public function reply(int $id): ResponseInterface
    {
        $review = $this->reviewModel->find($id);
        $owner = session()->get('app_user')['sub'];
        $business = $review ? LiveBusinessProfile::ownedBusiness((int) $review['business_id'], $owner) : null;
        if (!$business) {
            return $this->result(404, 'Review not found.');
        }
        $comment = $this->request->getJSON(true)['reply_comment'] ?? null;
        if (!is_string($comment) || trim($comment) === '' || strlen(trim($comment)) > 4096) {
            return $this->result(422, 'Enter a reply of up to 4096 bytes.');
        }
        $db = db_connect();
        $startedTransaction = false;
        try {
            $response = LiveBusinessProfile::forBusiness($business, $owner)->reply($business, $review['google_review_id'], trim($comment));
            $data = ['reply_comment' => $response['comment'] ?? trim($comment), 'reply_status' => 'replied',
                'reply_updated_at' => gmdate('Y-m-d H:i:s', isset($response['updateTime']) ? strtotime($response['updateTime']) : time())];
            $db->transException(true)->transStart();
            $startedTransaction = true;
            if (!$this->reviewModel->update($id, $data)
                || !$this->audit($business, 'review_replied', (string) $id, $review['reply_comment'], $data['reply_comment'])
                || !$db->transComplete()) {
                throw new \RuntimeException('Could not save the review reply.');
            }
            return $this->result(200, 'Reply published to Google.', array_replace($review, $data));
        } catch (Throwable $error) {
            if ($startedTransaction) {
                $db->transRollback();
                $db->resetTransStatus();
            }
            $message = $this->message($error);
            $this->audit($business, 'review_replied', (string) $id, $review['reply_comment'], trim($comment), $message);
            return $this->result(502, $message);
        }
    }

    public function automateTest(): ResponseInterface
    {
        $input = $this->request->getJSON(true) ?? [];
        $id = filter_var($input['review_id'] ?? 0, FILTER_VALIDATE_INT);
        $review = $id ? $this->reviewModel->find($id) : null;
        if (!$review || !LiveBusinessProfile::ownedBusiness((int) $review['business_id'], session()->get('app_user')['sub'])) {
            return $this->result(404, 'Review not found.');
        }
        if (!ReviewModel::isEligibleForAiAutomation((int) $review['star_rating'])) {
            return $this->result(422, 'Automated drafts are only available for 4- and 5-star reviews.');
        }
        try {
            $draft = (new ReviewDraft())->generate((int) $review['star_rating']);
            return $this->result(200, 'Dry-run draft generated. Review and submit it manually.', [
                'dry_run' => true, 'draft' => $draft,
            ]);
        } catch (Throwable) {
            return $this->result(502, 'Could not generate a draft. You can still write a reply manually.');
        }
    }

    private function audit(array $business, string $action, string $id, ?string $previous, ?string $current, ?string $error = null): bool
    {
        return $this->historyModel->record([
            'business_id' => $business['id'], 'google_account_id' => $business['google_account_id'],
            'action_type' => $action, 'entity_type' => 'review', 'entity_id' => $id,
            'previous_value' => $previous, 'new_value' => $current, 'status' => $error ? 'failed' : 'success', 'error_details' => $error,
        ]);
    }

    private function message(Throwable $error): string
    {
        return $error instanceof BusinessProfileImportFailure ? $error->getMessage()
            : 'The Google operation could not be confirmed. Reimport reviews before retrying a reply.';
    }

    private function result(int $status, string $message, ?array $data = null): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['success' => $status < 400, 'message' => $message, 'data' => $data]);
    }
}
