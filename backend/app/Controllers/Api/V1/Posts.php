<?php
namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\ChangeHistoryModel;
use App\Services\LiveBusinessProfile;
use App\Services\PostPublication;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class Posts extends BaseController
{
    public function index(): ResponseInterface
    {
        $posts = db_connect()->table('posts')->where('owner_sub', $this->owner())
            ->orderBy('id', 'DESC')->get()->getResultArray();
        $publisher = new PostPublication();
        return $this->result(200, 'Posts retrieved.', array_map($publisher->withDestinations(...), $posts));
    }

    public function create(): ResponseInterface
    {
        $input = $this->request->getJSON(true) ?? [];
        $summary = is_string($input['summary'] ?? null) ? trim($input['summary']) : '';
        $media = $input['media_type'] ?? 'NONE';
        $mediaUrl = $input['media_url'] ?? null;
        $action = $input['call_to_action_type'] ?? 'NONE';
        $actionUrl = $input['call_to_action_url'] ?? null;
        $ids = $input['business_ids'] ?? null;
        if ($summary === '' || mb_strlen($summary) > 1500 || !is_array($ids) || !$ids
            || !in_array($media, ['NONE', 'PHOTO'], true) || ($media === 'PHOTO' && !$this->https($mediaUrl))
            || !in_array($action, ['NONE', 'LEARN_MORE', 'BOOK', 'ORDER', 'SHOP', 'SIGN_UP', 'CALL'], true)
            || (!in_array($action, ['NONE', 'CALL'], true) && !$this->https($actionUrl))) {
            return $this->result(422, 'Enter up to 1500 characters, choose locations, and use HTTPS links for any photo or action URL.');
        }

        $scheduled = $input['scheduled_at'] ?? null;
        if ($scheduled !== null) {
            if (!is_string($scheduled) || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)$/D', $scheduled)
                || strtotime($scheduled) <= time()) {
                return $this->result(422, 'Use a future ISO 8601 schedule with a timezone.');
            }
            $scheduled = gmdate('Y-m-d H:i:s', strtotime($scheduled));
        }

        $businesses = [];
        foreach ($ids as $id) {
            $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $business = $id ? LiveBusinessProfile::ownedBusiness($id, $this->owner()) : null;
            if (!$business) {
                return $this->result(404, 'A selected business location was not found.');
            }
            $businesses[$id] = $business;
        }

        $db = db_connect();
        try {
            $db->transException(true)->transStart();
            $now = gmdate('Y-m-d H:i:s');
            $post = ['owner_sub' => $this->owner(), 'summary' => $summary, 'media_type' => $media,
                'media_url' => $media === 'PHOTO' ? $mediaUrl : null, 'scheduled_at' => $scheduled,
                'call_to_action_type' => $action, 'call_to_action_url' => in_array($action, ['NONE', 'CALL'], true) ? null : $actionUrl,
                'status' => $scheduled ? 'scheduled' : 'draft', 'created_at' => $now, 'updated_at' => $now];
            $db->table('posts')->insert($post);
            $post['id'] = (int) $db->insertID();
            foreach ($businesses as $business) {
                $db->table('post_destinations')->insert(['post_id' => $post['id'], 'business_id' => $business['id'],
                    'status' => 'pending', 'created_at' => $now, 'updated_at' => $now]);
                $this->audit($post, $business['id'], $business['google_account_id'], null, $post['status']);
            }
            if (!$db->transComplete()) {
                throw new \RuntimeException('Could not save the post.');
            }
            return $this->result(201, 'Post saved.', (new PostPublication())->withDestinations($post));
        } catch (Throwable) {
            $db->transRollback();
            return $this->result(500, 'Unable to save the post.');
        }
    }

    public function delete(int $id): ResponseInterface
    {
        $db = db_connect();
        $post = $db->table('posts')->where('id', $id)->where('owner_sub', $this->owner())->get()->getRowArray();
        if (!$post) {
            return $this->result(404, 'Post not found.');
        }
        try {
            $db->transException(true)->transStart();
            $db->table('posts')->where('id', $id)->whereIn('status', ['draft', 'scheduled'])
                ->update(['status' => 'cancelled', 'updated_at' => gmdate('Y-m-d H:i:s')]);
            if ($db->affectedRows() !== 1) {
                $db->transRollback();
                return $this->result(409, 'Only an unpublished draft or scheduled post can be cancelled.');
            }
            foreach ((new PostPublication())->withDestinations($post)['destinations'] as $destination) {
                $this->audit($post, $destination['business_id'], $destination['google_account_id'], $post['status'], 'cancelled');
            }
            if (!$db->transComplete()) {
                throw new \RuntimeException('Could not cancel the post.');
            }
            return $this->result(200, 'Post cancelled.', ['id' => $id]);
        } catch (Throwable) {
            $db->transRollback();
            return $this->result(500, 'Unable to cancel the post.');
        }
    }

    public function publishNow(int $id): ResponseInterface
    {
        try {
            $post = (new PostPublication())->publish($id, $this->owner());
            return $post ? $this->result(200, 'Publication status retrieved.', $post) : $this->result(404, 'Post not found.');
        } catch (Throwable) {
            db_connect()->transRollback();
            return $this->result(502, 'Publication could not be confirmed. Check Google before rescheduling.');
        }
    }

    private function audit(array $post, int $business, int $account, ?string $previous, string $status): void
    {
        if (!model(ChangeHistoryModel::class)->record([
            'business_id' => $business, 'google_account_id' => $account, 'action_type' => 'post_' . $status,
            'entity_type' => 'post', 'entity_id' => (string) $post['id'], 'field_name' => 'status',
            'previous_value' => $previous, 'new_value' => $status, 'status' => 'success',
        ])) {
            throw new \RuntimeException('Could not save the post audit.');
        }
    }

    private function https(mixed $url): bool
    {
        return is_string($url) && strlen($url) <= 512 && filter_var($url, FILTER_VALIDATE_URL)
            && parse_url($url, PHP_URL_SCHEME) === 'https' && parse_url($url, PHP_URL_USER) === null;
    }

    private function owner(): string
    {
        return session()->get('app_user')['sub'];
    }

    private function result(int $status, string $message, ?array $data = null): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['success' => $status < 400, 'message' => $message, 'data' => $data]);
    }
}
