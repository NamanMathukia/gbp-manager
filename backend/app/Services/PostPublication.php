<?php

// Claims a draft or due schedule once, publishes it per location, and saves each result in Change History.
namespace App\Services;

use App\Models\ChangeHistoryModel;
use RuntimeException;
use Throwable;

final class PostPublication
{
    public function publish(int $id, string $owner, bool $scheduledOnly = false): ?array
    {
        $db = db_connect();
        $post = $db->table('posts')->where('id', $id)->where('owner_sub', $owner)->get()->getRowArray();
        if (!$post) {
            return null;
        }
        // Keep an unpublished post retryable if its local attachment has no active public URL.
        if (in_array($post['status'], ['draft', 'scheduled'], true)) {
            PostMediaStorage::forPublication($post, $owner);
        }
        $claim = $db->table('posts')->where('id', $id)->where('owner_sub', $owner)
            ->whereIn('status', $scheduledOnly ? ['scheduled'] : ['draft', 'scheduled']);
        if ($scheduledOnly) {
            $claim->where('scheduled_at <=', gmdate('Y-m-d H:i:s'));
        }
        $claim->update(['status' => 'publishing', 'updated_at' => gmdate('Y-m-d H:i:s')]);
        if ($db->affectedRows() !== 1) {
            $current = $db->table('posts')->where('id', $id)->where('owner_sub', $owner)->get()->getRowArray();
            return $current ? $this->withDestinations($current) : null;
        }

        // A draft edit may have committed between the original read and our publication claim.
        $post = $db->table('posts')->where('id', $id)->where('owner_sub', $owner)->get()->getRowArray();
        try {
            $publicationPost = PostMediaStorage::forPublication($post, $owner);
        } catch (\InvalidArgumentException $error) {
            $db->table('posts')->where('id', $id)->where('status', 'publishing')
                ->update(['status' => $post['scheduled_at'] ? 'scheduled' : 'draft']);
            throw $error;
        }
        $failed = false;
        $audit = model(ChangeHistoryModel::class);
        foreach ($this->withDestinations($post)['destinations'] as $destination) {
            if ($destination['status'] !== 'pending') {
                $failed = $failed || $destination['status'] === 'failed';
                continue;
            }
            $business = LiveBusinessProfile::ownedBusiness((int) $destination['business_id'], $owner);
            $message = null;
            $resource = null;
            try {
                if (!$business) {
                    throw new RuntimeException('The location no longer has an active connection.');
                }
                $resource = LiveBusinessProfile::forBusiness($business, $owner)->publish($business, $publicationPost);
            } catch (Throwable $error) {
                $failed = true;
                $message = $error instanceof BusinessProfileImportFailure ? $error->getMessage()
                    : 'Publication could not be confirmed. Check the Google profile before scheduling the post again.';
            }

            $now = gmdate('Y-m-d H:i:s');
            $db->transException(true)->transStart();
            $db->table('post_destinations')->where('id', $destination['id'])->update([
                'status' => $message ? 'failed' : 'published', 'google_post_id' => $resource,
                'published_at' => $message ? null : $now, 'error_message' => $message, 'updated_at' => $now,
            ]);
            $saved = $audit->record([
                'business_id' => $destination['business_id'], 'google_account_id' => $destination['google_account_id'],
                'action_type' => 'post_dispatched', 'entity_type' => 'post', 'entity_id' => (string) $id,
                'field_name' => 'status', 'previous_value' => 'pending', 'new_value' => $message ? 'failed' : 'published',
                'status' => $message ? 'failed' : 'success', 'error_details' => $message,
            ]);
            if (!$saved || !$db->transComplete()) {
                $db->transRollback();
                throw new RuntimeException('The publication result could not be saved.');
            }
        }

        $post['status'] = $failed ? 'failed' : 'published';
        $db->table('posts')->where('id', $id)->where('status', 'publishing')->update([
            'status' => $post['status'], 'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return $this->withDestinations($post);
    }

    public function withDestinations(array $post): array
    {
        $post['destinations'] = db_connect()->table('post_destinations')
            ->select('post_destinations.*, businesses.location_name, businesses.google_account_id')
            ->join('businesses', 'businesses.id = post_destinations.business_id')
            ->where('post_id', $post['id'])->get()->getResultArray();
        return $post;
    }
}
