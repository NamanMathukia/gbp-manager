<?php
namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\ChangeHistoryModel;
use App\Services\LiveBusinessProfile;
use App\Services\LocalPostContent;
use App\Services\BusinessProfileImportFailure;
use InvalidArgumentException;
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

    public function create(?int $id = null): ResponseInterface
    {
        $input = $this->request->getJSON(true) ?? [];
        $db = db_connect();
        $previous = $id === null ? null : $db->table('posts')->where('owner_sub', $this->owner())
            ->where('id', $id)->get()->getRowArray();
        if ($id !== null && !$previous) {
            return $this->result(404, 'Post not found.');
        }
        try {
            $details = LocalPostContent::details($input);
            $content = $this->content($input, $details['topic_type'], $previous);
        } catch (InvalidArgumentException $error) {
            return $this->result(422, $error->getMessage());
        }
        $ids = $input['business_ids'] ?? null;
        if (!is_array($ids) || !$ids) {
            return $this->result(422, 'Choose at least one business location.');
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
        foreach ($ids as $locationId) {
            $locationId = filter_var($locationId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $business = $locationId ? LiveBusinessProfile::ownedBusiness($locationId, $this->owner()) : null;
            if (!$business) {
                return $this->result(404, 'A selected business location was not found.');
            }
            $businesses[$locationId] = $business;
        }

        $db = db_connect();
        try {
            $db->transException(true)->transStart();
            $now = gmdate('Y-m-d H:i:s');
            $post = $content + ['owner_sub' => $this->owner(), 'scheduled_at' => $scheduled,
                'post_details' => json_encode($details, JSON_THROW_ON_ERROR),
                'status' => $scheduled ? 'scheduled' : 'draft', 'updated_at' => $now];
            if ($id === null) {
                $post['created_at'] = $now;
                $db->table('posts')->insert($post);
                $post['id'] = (int) $db->insertID();
            } else {
                $query = $db->table('posts')->where('id', $id)->where('owner_sub', $this->owner());
                $locked = $db->query($query->getCompiledSelect() . ($db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : ''))
                    ->getRowArray();
                if (!$locked || !in_array($locked['status'], ['draft', 'scheduled'], true) || $locked !== $previous) {
                    $db->transRollback();
                    return $this->result(409, 'This draft changed or is already publishing. Reload Posts and try again.');
                }
                $db->table('posts')->where('id', $id)->update($post);
                $db->table('post_destinations')->where('post_id', $id)->delete();
                $post['id'] = $id;
                $post['created_at'] = $locked['created_at'];
            }
            foreach ($businesses as $business) {
                $db->table('post_destinations')->insert(['post_id' => $post['id'], 'business_id' => $business['id'],
                    'status' => 'pending', 'created_at' => $now, 'updated_at' => $now]);
                $this->audit($post, $business['id'], $business['google_account_id'], $previous['status'] ?? null, $post['status']);
            }
            if (!$db->transComplete()) {
                throw new \RuntimeException('Could not save the post.');
            }
            return $this->result($id === null ? 201 : 200, 'Post saved.', (new PostPublication())->withDestinations($post));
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

    public function googleIndex(int $businessId): ResponseInterface
    {
        $token = (string) ($this->request->getGet('page_token') ?? '');
        return $this->google($businessId, fn ($client, $business) =>
            $this->result(200, 'Google posts retrieved.', $client->localPosts($business, $token)));
    }

    public function googleShow(int $businessId, string $id): ResponseInterface
    {
        return $this->google($businessId, fn ($client, $business) =>
            $this->result(200, 'Google post retrieved.', $client->localPost($business, $id)));
    }

    public function googleUpdate(int $businessId, string $id): ResponseInterface
    {
        return $this->google($businessId, function ($client, $business) use ($id) {
            $previous = $client->localPost($business, $id);
            $input = $this->request->getJSON(true) ?? [];
            $input['topic_type'] = $previous['topicType'] ?? 'STANDARD';
            $details = LocalPostContent::details($input, $input['topic_type']);
            $body = LocalPostContent::googleBody($this->content($input, $details['topic_type']), $details);
            $fields = [];
            $requested = $input['fields'] ?? [];
            if (!is_array($requested)) {
                throw new InvalidArgumentException('Select valid post fields to update.');
            }
            $allowed = match ($details['topic_type']) {
                'OFFER' => ['summary', 'event', 'offer', 'media'],
                'EVENT' => ['summary', 'event', 'callToAction', 'media'],
                'ALERT' => ['summary', 'callToAction'],
                default => ['summary', 'callToAction', 'media'],
            };
            foreach (array_intersect($allowed, $requested) as $field) {
                $fields[$field] = $body[$field] ?? match ($field) {
                    'media' => [], 'offer' => (object) [], default => null,
                };
            }
            if (!$fields) {
                return $this->result(200, 'No post changes to save.', $previous);
            }
            $updated = $this->googleWrite($business, $id, 'updated', $previous,
                fn () => $client->updateLocalPost($business, $id, $fields));
            return $this->result(200, 'Google accepted the post edit.', $updated);
        });
    }

    public function googleDelete(int $businessId, string $id): ResponseInterface
    {
        return $this->google($businessId, function ($client, $business) use ($id) {
            $previous = $client->localPost($business, $id);
            $this->googleWrite($business, $id, 'deleted', $previous,
                fn () => $client->deleteLocalPost($business, $id));
            return $this->result(200, 'Post deleted from Google.');
        });
    }

    private function google(int $businessId, callable $operation): ResponseInterface
    {
        $business = LiveBusinessProfile::ownedBusiness($businessId, $this->owner());
        if (!$business) {
            return $this->result(404, 'Business location not found.');
        }
        try {
            return $operation(LiveBusinessProfile::forBusiness($business, $this->owner()), $business);
        } catch (InvalidArgumentException $error) {
            return $this->result(422, $error->getMessage());
        } catch (BusinessProfileImportFailure $error) {
            return $this->result(match ($error->getCode()) {
                400 => 422, 403 => 403, 404 => 404, 429 => 429, default => 502,
            }, $error->getMessage());
        } catch (Throwable $error) {
            return $this->result(502, 'The Google post operation could not be confirmed. Refresh the list before retrying.');
        }
    }

    private function googleWrite(array $business, string $id, string $action, array $previous, callable $write): ?array
    {
        $record = ['business_id' => $business['id'], 'google_account_id' => $business['google_account_id'],
            'action_type' => 'post_' . $action, 'entity_type' => 'post', 'entity_id' => $id,
            'previous_value' => json_encode($previous, JSON_THROW_ON_ERROR)];
        try {
            $next = $write();
        } catch (Throwable $error) {
            model(ChangeHistoryModel::class)->record($record + ['status' => 'failed']);
            throw $error;
        }
        if (!model(ChangeHistoryModel::class)->record($record + [
            'new_value' => $next === null ? null : json_encode($next, JSON_THROW_ON_ERROR), 'status' => 'success',
        ])) {
            throw new \RuntimeException('Could not save the post audit.');
        }
        return $next;
    }

    private function content(array $input, string $topic, ?array $previous = null): array
    {
        $summary = is_string($input['summary'] ?? null) ? trim($input['summary']) : '';
        $action = $topic === 'OFFER' ? 'NONE' : ($input['call_to_action_type'] ?? 'NONE');
        $actionUrl = $input['call_to_action_url'] ?? null;
        $media = $input['media_type'] ?? $previous['media_type'] ?? 'NONE';
        $url = $input['media_url'] ?? $previous['media_url'] ?? null;
        if (!empty($input['media_key'])) {
            [$media, $url] = PostMedia::resolve((string) $input['media_key'], $this->owner());
        }
        if (mb_strlen($summary) > 1500 || ($summary === '' && !in_array($topic, ['EVENT', 'OFFER'], true))
            || !in_array($media, ['NONE', 'PHOTO', 'VIDEO'], true) || ($media !== 'NONE' && !LocalPostContent::https($url))
            || !in_array($action, ['NONE', 'LEARN_MORE', 'BOOK', 'ORDER', 'SHOP', 'SIGN_UP', 'CALL', 'GET_OFFER'], true)
            || (!in_array($action, ['NONE', 'CALL'], true) && !LocalPostContent::https($actionUrl))) {
            throw new InvalidArgumentException('Check the post text, attachment, and HTTPS action link.');
        }
        return ['summary' => $summary, 'media_type' => $media, 'media_url' => $media === 'NONE' ? null : $url,
            'call_to_action_type' => $action,
            'call_to_action_url' => in_array($action, ['NONE', 'CALL'], true) ? null : $actionUrl];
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
