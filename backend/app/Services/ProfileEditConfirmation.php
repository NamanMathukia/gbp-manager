<?php

// Tracks intended field values and reconciles them against the consumer-facing Google profile after a sync.

namespace App\Services;

use App\Models\ChangeHistoryModel;
use RuntimeException;
use Throwable;

final class ProfileEditConfirmation
{
    public const LEGACY_PATHS = [
        'location_name' => 'title', 'website_url' => 'websiteUri',
        'phone_number' => 'phoneNumbers.primaryPhone', 'profile_description' => 'profile.description',
    ];

    private const FIELD_PATHS = [
        'description' => 'profile.description', 'openingDate' => 'openInfo.openingDate', 'status' => 'openInfo.status',
    ];

    public static function locationEdits(array $input, array $current, array $body): array
    {
        $edits = [];
        foreach (array_keys($input) as $field) {
            $path = self::FIELD_PATHS[$field] ?? $field;
            // These compound inputs are edited together but each visible value can be checked separately.
            $parts = match ($field) {
                'phoneNumbers' => ['primaryPhone', 'additionalPhones'],
                'categories' => ['primaryCategory', 'additionalCategories'],
                default => [],
            };
            if ($parts) {
                foreach ($parts as $part) {
                    $edits += self::edit($part, $path . '.' . $part, $current, $body);
                }
            } elseif (array_key_exists(explode('.', $path)[0], $body)) {
                $edits += self::edit($field, $path, $current, $body);
            }
        }
        return $edits;
    }

    private static function edit(string $label, string $path, array $before, array $after): array
    {
        $old = self::value($before, $path);
        $new = self::value($after, $path);
        return self::same($new, $old, $path) ? [] : [$label => [
            'path' => $path, 'before' => $old, 'expected' => $new,
        ]];
    }

    public static function legacyEdits(array $input, array $current): array
    {
        $edits = [];
        foreach ($input as $field => $value) {
            $path = self::LEGACY_PATHS[$field];
            $before = self::value($current, $path);
            if (!self::same($before, $value, $path)) {
                $edits[$field] = ['path' => $path, 'before' => $before, 'expected' => $value];
            }
        }
        return $edits;
    }

    public static function attributeEdits(array $input, array $current, array $wire): array
    {
        $before = array_column($current, 'value', 'id');
        $expected = array_column($wire, null, 'name');
        $edits = [];
        foreach ($input as $field => $value) {
            $old = $before[$field] ?? null;
            $name = 'attributes/' . $field;
            if (!self::same($old, $value, $name)) {
                $edits[$field] = ['path' => $name, 'before' => $old, 'value' => $value,
                    'expected' => $expected[$name] ?? null];
            }
        }
        return $edits;
    }

    public function record(array $business, array $edits, string $submittedAt, ?string $failure = null): void
    {
        if (!$edits) {
            return;
        }
        $db = db_connect();
        $db->transException(true)->transStart();
        try {
            $history = model(ChangeHistoryModel::class);
            foreach ($edits as $field => $edit) {
                if (!$history->record([
                    'business_id' => $business['id'], 'google_account_id' => $business['google_account_id'],
                    'action_type' => str_starts_with($edit['path'], 'attributes/') ? 'profile_attributes_updated' : 'profile_updated',
                    'entity_type' => 'business', 'entity_id' => (string) $business['id'], 'field_name' => $field,
                    'previous_value' => json_encode([$field => $edit['before']], JSON_THROW_ON_ERROR),
                    'new_value' => json_encode([$field => array_key_exists('value', $edit) ? $edit['value'] : $edit['expected']], JSON_THROW_ON_ERROR),
                    'google_confirmation' => json_encode(['path' => $edit['path'], 'expected' => $edit['expected']], JSON_THROW_ON_ERROR),
                    'status' => $failure === null ? 'pending' : 'failed', 'error_details' => $failure, 'created_at' => $submittedAt,
                ])) {
                    throw new RuntimeException('Could not record the profile edit.');
                }
            }
            if (!$db->transComplete()) {
                throw new RuntimeException('Could not save the profile edit history.');
            }
        } catch (Throwable $error) {
            $db->transRollback();
            $db->resetTransStatus();
            throw $error;
        }
    }

    public static function rejection(Throwable $error): ?string
    {
        return $error instanceof BusinessProfileImportFailure && in_array($error->getCode(), [400, 401, 403, 404, 422, 429], true)
            ? ($error->getCode() === 400 ? 'Google rejected the profile update. Check the submitted values.' : $error->getMessage())
            : null;
    }

    public function reconcile(LiveBusinessProfile $google, array $business): void
    {
        $db = db_connect();
        $rows = $db->table('change_history')->where('business_id', $business['id'])
            ->where('google_account_id', $business['google_account_id'])->where('status', 'pending')
            ->where('google_confirmation IS NOT NULL')->orderBy('id', 'DESC')->get()->getResultArray();
        // Fetch one Google snapshot per kind for every pending edit on this location.
        $groups = [];
        foreach ($rows as $row) {
            $target = json_decode($row['google_confirmation'], true);
            $path = $target['path'] ?? '';
            if (!is_string($path) || $path === '' || !array_key_exists('expected', $target)) {
                continue;
            }
            $groups[str_starts_with($path, 'attributes/') ? 'attributes' : 'profile'][] = [$row, $target];
        }

        foreach ($groups as $kind => $entries) {
            try {
                $snapshot = $google->profileEditStatus($business, $kind === 'attributes');
                $checked = [];
                foreach ($entries as [$row, $target]) {
                    $path = $target['path'];
                    $outcome = self::outcome($snapshot, $target, $row['created_at'], !isset($checked[$path]));
                    $checked[$path] = true;
                    // Google reports the latest edit. Do not apply its rejection to an older local attempt.
                    if (($outcome['status'] ?? null) === 'failed') {
                        $parts = explode('.', $path);
                        $fieldNames = [$row['field_name'], end($parts), ...array_keys(self::LEGACY_PATHS, $path, true)];
                        $newer = $db->table('change_history')->where('business_id', $business['id'])
                            ->where('google_account_id', $business['google_account_id'])->where('id >', $row['id'])
                            ->whereIn('field_name', array_unique($fieldNames))->where('google_confirmation IS NOT NULL')
                            ->countAllResults();
                        if ($newer) continue;
                    }
                    if ($outcome) {
                        $db->table('change_history')->where('id', $row['id'])->where('status', 'pending')->update($outcome + [
                            'confirmed_at' => gmdate('Y-m-d H:i:s'),
                        ]);
                    }
                }
            } catch (Throwable) {
                // Profile sync can succeed while Google's edit-status endpoint is unavailable.
                log_message('debug', 'Google edit confirmation unavailable for business {id}.', ['id' => $business['id']]);
            }
        }
    }

    public static function outcome(array $snapshot, array $target, string $createdAt, bool $latest = true): ?array
    {
        $path = $target['path'];
        if (str_starts_with($path, 'attributes/')) {
            $entry = $snapshot[$path] ?? null;
            $live = $entry['attributeSeenByConsumers'] ?? null;
            $metadata = $entry['extendedFieldData'] ?? [];
            if (!$entry) return null;
        } else {
            $root = explode('.', $path)[0];
            $field = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $root));
            $metadata = $snapshot['extendedFieldData'][$field] ?? [];
            $consumer = $snapshot['locationSeenByConsumers'] ?? null;
            $hasLiveProfile = is_array($consumer) && !empty($consumer['name']);
            $live = $hasLiveProfile ? self::value($consumer, $path) : null;
        }

        $stage = $metadata['lastEditLifecycleStage'] ?? '';
        $updated = strtotime($metadata['updateTime'] ?? '');
        $submitted = strtotime($createdAt . ' UTC');
        $matchesLive = (!isset($hasLiveProfile) || $hasLiveProfile) && self::same($target['expected'], $live, $path);
        if ($matchesLive && isset($hasLiveProfile) && str_contains($path, '.')
            && $stage === 'EDIT_LIFECYCLE_STAGE_REJECTED') {
            return ['status' => 'success', 'error_details' => null];
        }
        if ($stage === 'EDIT_LIFECYCLE_STAGE_REJECTED' && $latest && ($metadata['source'] ?? '') === 'SOURCE_API'
            && $updated !== false && $updated >= $submitted) {
            $reason = $metadata['rejectionReason'] ?? '';
            $reason = is_string($reason) && preg_match('/^[A-Z0-9_]{1,100}$/D', $reason)
                ? ' Reason: ' . strtolower(str_replace('_', ' ', $reason)) . '.' : '';
            return ['status' => 'failed', 'error_details' => 'Google rejected this edit.' . $reason];
        }
        if (in_array($stage, ['EDIT_LIFECYCLE_STAGE_PENDING', 'EDIT_LIFECYCLE_STAGE_DRAFT', 'EDIT_LIFECYCLE_STAGE_REJECTED'], true)) {
            return null;
        }
        return $matchesLive ? ['status' => 'success', 'error_details' => null] : null;
    }

    private static function value(array $profile, string $path): mixed
    {
        $value = $profile;
        foreach (explode('.', $path) as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }
        return $value;
    }

    private static function same(mixed $expected, mixed $actual, string $path): bool
    {
        if (in_array($expected, [null, '', []], true)) {
            return in_array($actual, [null, '', []], true);
        }
        if (is_array($expected) && is_array($actual)) {
            if (array_is_list($expected)) {
                if (!array_is_list($actual) || count($expected) !== count($actual)) return false;
                foreach ($expected as $index => $value) {
                    if (str_ends_with($path, 'addressLines')) {
                        if (!self::same($value, $actual[$index], $path)) return false;
                        continue;
                    }
                    foreach ($actual as $key => $candidate) {
                        if (self::same($value, $candidate, $path)) {
                            unset($actual[$key]);
                            continue 2;
                        }
                    }
                    return false;
                }
                return true;
            }
            // Compare the values we submitted. Google can add metadata and omit zero-valued time parts.
            foreach ($expected as $key => $value) {
                $actualValue = $actual[$key] ?? (in_array($key, ['hours', 'minutes', 'seconds', 'nanos'], true) ? 0 : null);
                if (!self::same($value, $actualValue, $path . '.' . $key)) return false;
            }
            return true;
        }
        if (is_string($expected) && is_string($actual) && str_contains($path, 'Category') && str_ends_with($path, '.name')) {
            return str_replace('categories/', '', $expected) === str_replace('categories/', '', $actual);
        }
        return $expected === $actual;
    }
}
