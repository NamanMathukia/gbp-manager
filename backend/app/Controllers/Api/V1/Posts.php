<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\BusinessModel;
use App\Models\PostModel;
use App\Models\PostDestinationModel;
use App\Models\ChangeHistoryModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class Posts extends BaseController
{
    private PostModel $postModel;
    private PostDestinationModel $destinationModel;
    private BusinessModel $businessModel;
    private ChangeHistoryModel $historyModel;

    public function __construct()
    {
        $this->postModel        = new PostModel();
        $this->destinationModel = new PostDestinationModel();
        $this->businessModel    = new BusinessModel();
        $this->historyModel     = new ChangeHistoryModel();
    }

    /**
     * List business posts with their multi-location publication statuses.
     *
     * GET /api/v1/posts
     */
    public function index(): ResponseInterface
    {
        try {
            $posts = $this->postModel->orderBy('created_at', 'DESC')->findAll();

            // Attach destinations to each post
            foreach ($posts as &$post) {
                $destinations = $this->destinationModel
                    ->select('post_destinations.*, businesses.location_name')
                    ->join('businesses', 'businesses.id = post_destinations.business_id', 'left')
                    ->where('post_destinations.post_id', $post['id'])
                    ->findAll();

                $post['destinations'] = $destinations;
            }

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Posts retrieved successfully.',
                'data'    => $posts,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Posts fetch failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to retrieve posts.',
                'data'    => null,
            ]);
        }
    }

    /**
     * Create and schedule a new business update across single or multiple locations.
     *
     * POST /api/v1/posts
     * Body: {
     *   "summary": string (required),
     *   "call_to_action_type": string (optional: NONE|LEARN_MORE|CALL|BOOK|ORDER|SIGN_UP),
     *   "call_to_action_url": string (optional URL),
     *   "media_type": string (optional: NONE|PHOTO|VIDEO, default: NONE),
     *   "media_url": string (optional URL),
     *   "scheduled_at": string (datetime or null for immediate draft),
     *   "business_ids": int[] (array of target business location IDs)
     * }
     */
    public function create(): ResponseInterface
    {
        try {
            $rawInput = $this->request->getJSON(true) ?? $this->request->getRawInput();

            $summary          = trim((string) ($rawInput['summary'] ?? ''));
            $ctaType          = trim((string) ($rawInput['call_to_action_type'] ?? 'NONE'));
            $ctaUrl           = trim((string) ($rawInput['call_to_action_url'] ?? ''));
            $mediaType        = strtoupper(trim((string) ($rawInput['media_type'] ?? 'NONE')));
            $mediaUrl         = trim((string) ($rawInput['media_url'] ?? ''));
            $scheduledAt      = !empty($rawInput['scheduled_at']) ? trim((string) $rawInput['scheduled_at']) : null;
            $businessIds      = $rawInput['business_ids'] ?? [];

            if (empty($summary)) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => 'Post summary is required.',
                    'data'    => null,
                ]);
            }

            if (!in_array($mediaType, ['NONE', 'PHOTO', 'VIDEO'], true)) {
                $mediaType = 'NONE';
            }

            if (empty($businessIds) || !is_array($businessIds)) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => 'At least one target business location must be selected.',
                    'data'    => null,
                ]);
            }

            // Determine status
            $status = !empty($scheduledAt) ? 'scheduled' : 'draft';

            $postData = [
                'summary'             => $summary,
                'call_to_action_type' => $ctaType ?: null,
                'call_to_action_url'  => $ctaUrl ?: null,
                'media_type'          => $mediaType,
                'media_url'           => $mediaUrl ?: null,
                'scheduled_at'        => $scheduledAt,
                'status'              => $status,
            ];

            if (!$this->postModel->insert($postData)) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => 'Failed to create post record.',
                    'data'    => $this->postModel->errors(),
                ]);
            }

            $postId = $this->postModel->getInsertID();

            // Insert per-location destinations
            $destinations = [];
            foreach ($businessIds as $bId) {
                $destData = [
                    'post_id'        => (int) $postId,
                    'business_id'    => (int) $bId,
                    'google_post_id' => null,
                    'status'         => 'pending',
                    'error_message'  => null,
                    'published_at'   => null,
                ];
                $this->destinationModel->insert($destData);
                $destData['id'] = $this->destinationModel->getInsertID();
                $destinations[] = $destData;

                // Log audit record for each targeted business
                $this->historyModel->record([
                    'business_id'       => (int) $bId,
                    'google_account_id' => 1,
                    'action_type'       => 'post_scheduled',
                    'entity_type'       => 'post',
                    'entity_id'         => (string) $postId,
                    'field_name'        => 'summary',
                    'previous_value'    => null,
                    'new_value'         => substr($summary, 0, 100),
                    'status'            => 'success',
                ]);
            }

            $createdPost = $this->postModel->find($postId);
            $createdPost['destinations'] = $destinations;

            return $this->response->setStatusCode(201)->setJSON([
                'success' => true,
                'message' => 'Business post created and scheduled successfully.',
                'data'    => $createdPost,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Post creation failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to schedule post.',
                'data'    => null,
            ]);
        }
    }

    /**
     * Delete or cancel a scheduled post.
     *
     * DELETE /api/v1/posts/:id
     */
    public function delete(int $id): ResponseInterface
    {
        try {
            $post = $this->postModel->find($id);

            if (!$post) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => 'Post not found.',
                    'data'    => null,
                ]);
            }

            // Remove destinations
            $this->destinationModel->where('post_id', $id)->delete();
            $this->postModel->delete($id);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Post removed successfully.',
                'data'    => ['id' => $id],
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Post deletion failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to delete post.',
                'data'    => null,
            ]);
        }
    }

    /**
     * Immediately dispatch/publish a post for test verification.
     *
     * POST /api/v1/posts/:id/publish-now
     */
    public function publishNow(int $id): ResponseInterface
    {
        try {
            $post = $this->postModel->find($id);

            if (!$post) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => 'Post not found.',
                    'data'    => null,
                ]);
            }

            $now = gmdate('Y-m-d H:i:s');

            // Update destinations to published
            $destinations = $this->destinationModel->where('post_id', $id)->findAll();
            foreach ($destinations as $dest) {
                $this->destinationModel->update($dest['id'], [
                    'status'         => 'published',
                    'google_post_id' => 'localPost_' . $id . '_' . $dest['business_id'],
                    'published_at'   => $now,
                    'error_message'  => null,
                ]);

                // Record audit log
                $this->historyModel->record([
                    'business_id'       => (int) $dest['business_id'],
                    'google_account_id' => 1,
                    'action_type'       => 'post_published',
                    'entity_type'       => 'post',
                    'entity_id'         => (string) $id,
                    'field_name'        => 'status',
                    'previous_value'    => 'pending',
                    'new_value'         => 'published',
                    'status'            => 'success',
                    'created_at'        => $now,
                ]);
            }

            // Update main post status
            $this->postModel->update($id, [
                'status' => 'published',
            ]);

            $updatedPost = $this->postModel->find($id);
            $updatedPost['destinations'] = $this->destinationModel->where('post_id', $id)->findAll();

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Post published across all target locations.',
                'data'    => $updatedPost,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Post publish failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to publish post.',
                'data'    => null,
            ]);
        }
    }
}
