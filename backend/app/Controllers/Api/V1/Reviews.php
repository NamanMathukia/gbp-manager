<?php

// Lists and imports reviews, sends manual replies, and previews review drafts for the current workspace.

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\BusinessModel;
use App\Models\ReviewModel;
use App\Models\ChangeHistoryModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;
use App\Services\LiveBusinessProfile;
use App\Services\ReviewDraft;
use App\Services\ReviewReplyPolicy;
use App\Services\ReviewImport;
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
            $policies = new ReviewReplyPolicy();
            $owner = session()->get('app_user')['sub'];
            $modes = [];
            foreach ($reviews as &$r) {
                $rating = (int) $r['star_rating'];
                $r['ai_eligible'] = ReviewModel::isEligibleForAiAutomation($rating);
                $r['reply_mode'] = $modes[$rating] ??= $policies->forRating($owner, $rating)['mode'];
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
            return $this->result(200, 'Reply published to Google.', array_replace($review, $data));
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
            $policy = (new ReviewReplyPolicy())->forRating(session()->get('app_user')['sub'], (int) $review['star_rating']);
            if ($policy['mode'] === 'manual') {
                return $this->result(409, 'This rating uses manual replies.');
            }
            $draft = $policy['mode'] === 'template' ? $policy['template']
                : (new ReviewDraft())->generate((int) $review['star_rating'], $review['comment'] ?? '');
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
