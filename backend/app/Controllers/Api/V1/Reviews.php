<?php

// Lists and imports reviews, sends manual replies, and evaluates template rules for the current workspace.

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\ReviewModel;
use App\Models\ChangeHistoryModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;
use App\Services\LiveBusinessProfile;
use App\Services\ReviewReplyRules;
use App\Services\ReviewImport;
use App\Services\BusinessProfileImportFailure;

class Reviews extends BaseController
{
    private ReviewModel $reviewModel;
    private ChangeHistoryModel $historyModel;

    public function __construct()
    {
        $this->reviewModel   = new ReviewModel();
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
                ->select('reviews.id, reviews.business_id, reviews.google_review_id, reviews.reviewer_name, reviews.reviewer_photo_url,
                    reviews.star_rating, reviews.comment, reviews.review_created_at, reviews.reply_comment,
                    reviews.reply_updated_at, reviews.reply_status, reviews.photo_present, reviews.auto_reply_attempted_at,
                    businesses.location_name, businesses.google_account_id')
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

            $rules = (new ReviewReplyRules())->all(session()->get('app_user')['sub']);
            foreach ($reviews as &$review) {
                $rule = ReviewReplyRules::match($rules, $review);
                $review['suggested_reply'] = $rule['template'] ?? null;
                $review['matched_rule'] = $rule['name'] ?? null;
                $review['photo_present'] = $review['photo_present'] === null ? null : (bool) $review['photo_present'];
            }
            unset($review);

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

        try {
            $imported = (new ReviewImport())->import($business, $owner);
            return $this->result(200, 'Reviews imported.', ['imported' => $imported]);
        } catch (Throwable $error) {
            return $this->result(502, $this->message($error));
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
        $lock = 'gbp_review_' . $id;
        if ((int) $db->query('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->getRowArray()['acquired'] !== 1) {
            return $this->result(409, 'A reply is being sent for this review. Try again shortly.');
        }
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
            return $this->result(200, 'Reply published to Google.', $data);
        } catch (Throwable $error) {
            if ($startedTransaction) {
                $db->transRollback();
                $db->resetTransStatus();
            }
            $message = $this->message($error);
            $this->audit($business, 'review_replied', (string) $id, $review['reply_comment'], trim($comment), $message);
            return $this->result(502, $message);
        } finally {
            $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    public function photo(int $id): ResponseInterface
    {
        $review = $this->reviewModel->find($id);
        $owner = session()->get('app_user')['sub'];
        if (!$review || !LiveBusinessProfile::ownedBusiness((int) $review['business_id'], $owner)) {
            return $this->result(404, 'Review not found.');
        }
        $input = $this->request->getJSON(true);
        if (!is_array($input) || !array_key_exists('photo_present', $input)
            || !in_array($input['photo_present'], [true, false, null], true)) {
            return $this->result(422, 'Choose With photo, Without photo, or Unknown.');
        }
        $photo = $input['photo_present'];
        if (!$this->reviewModel->update($id, ['photo_present' => $photo])) {
            return $this->result(500, 'Could not save the review photo status.');
        }
        $rule = ReviewReplyRules::match((new ReviewReplyRules())->all($owner), array_replace($review, ['photo_present' => $photo]));
        return $this->result(200, 'Review photo status saved.', [
            'photo_present' => $photo, 'suggested_reply' => $rule['template'] ?? null, 'matched_rule' => $rule['name'] ?? null,
        ]);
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
