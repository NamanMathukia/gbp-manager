<?php

// Compares successful Google pulls with the last stored snapshot and records each changed field once.
namespace App\Services;

use App\Models\ChangeHistoryModel;
use RuntimeException;
use Throwable;

final class BusinessProfileSync
{
    public const NOTIFICATION = 'google_profile_changed';
    private const HOURS_FIELDS = [
        'regularHours' => 'regular_hours', 'specialHours' => 'special_hours', 'moreHours' => 'more_hours',
    ];

    public function pull(LiveBusinessProfile $google, array $business, string $action): array
    {
        $capturedAt = microtime(true);
        $profile = $google->editableProfile($business);
        $attributes = null;
        try {
            $attributes = $google->locationAttributes($business);
        } catch (Throwable) {
            // An unavailable attribute response does not imply Google removed those attributes.
            log_message('debug', 'Google attributes could not be pulled for business {id}.', ['id' => $business['id']]);
        }

        $extended = null;
        $snapshot = db_connect()->table('business_profile_snapshots')->select('profile')
            ->where('business_id', $business['id'])->get()->getRowArray();
        $saved = $snapshot ? json_decode($snapshot['profile'], true) : null;
        if (empty($saved['hours_baseline_checked']) && !empty($business['last_sync_at'])) {
            try {
                $extended = $google->profileEditStatus($business, false);
            } catch (Throwable) {
                // A failed status read must not turn missing history into a guessed hours change.
            }
        }
        $updated = $this->store($business, $profile, $attributes, $capturedAt, $action, $extended);
        (new ProfileEditConfirmation())->reconcile($google, $business);
        return $updated;
    }

    public function store(
        array $business, array $profile, ?array $attributes, float $capturedAt, string $action, ?array $extended = null,
    ): array {
        if (($profile['name'] ?? null) !== $business['google_location_id'] || empty($profile['title'])) {
            throw new RuntimeException('Google returned an incomplete profile.');
        }
        $db = db_connect();
        $db->transException(true)->transStart();
        try {
            // Lock the business row even on the first sync, when a snapshot row does not yet exist.
            $query = $db->table('businesses')->where('id', $business['id'])->where('google_account_id', $business['google_account_id']);
            $current = $db->query($query->getCompiledSelect() . ($db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : ''))->getRowArray();
            if (!$current) throw new RuntimeException('This business is no longer available.');
            $snapshot = $db->table('business_profile_snapshots')->where('business_id', $business['id'])->get()->getRowArray();
            if ($snapshot && (float) $snapshot['captured_at'] >= $capturedAt) {
                $db->transComplete();
                return $current;
            }
            $saved = $snapshot ? json_decode($snapshot['profile'], true, flags: JSON_THROW_ON_ERROR) : null;
            $prior = $saved['fields'] ?? self::baseline($current);
            $knownAttributes = $saved['attributes_known'] ?? false;
            $next = self::fields($profile);
            if ($attributes === null) {
                $next += array_filter($prior, static fn ($key) => str_starts_with($key, 'attributes/'), ARRAY_FILTER_USE_KEY);
            } else {
                $next += self::attributes($attributes);
            }

            $history = model(ChangeHistoryModel::class);
            $entry = ['business_id' => $business['id'], 'google_account_id' => $business['google_account_id'],
                'entity_type' => 'business', 'entity_id' => (string) $business['id'], 'status' => 'success'];
            $changes = self::changes($prior, $next, $snapshot !== null, $knownAttributes);
            $hoursBaselineChecked = $saved['hours_baseline_checked'] ?? false;
            $recovered = [];
            if (!$hoursBaselineChecked && !empty($extended['locationSeenByConsumers']['name'])) {
                [$recovered, $hoursBaselineChecked] = $this->recoverHours($business, $extended, $changes);
            }
            foreach ($changes + $recovered as $field => [$before, $after]) {
                if (!$history->record($entry + [
                    'action_type' => self::NOTIFICATION, 'field_name' => $field,
                    'previous_value' => isset($recovered[$field]) ? null : json_encode([$field => $before], JSON_THROW_ON_ERROR),
                    'new_value' => json_encode([$field => $after], JSON_THROW_ON_ERROR),
                    'error_details' => isset($recovered[$field]) ? 'Google confirmed this hours edit. The previous hours were not recorded.' : null,
                ])) {
                    throw new RuntimeException('Could not record the Google profile notification.');
                }
            }
            $summary = (new BusinessProfileDiscovery())->mapLocation($profile);
            if (!$history->record($entry + [
                'action_type' => $action, 'field_name' => 'profile',
                'previous_value' => json_encode(array_intersect_key($current, $summary), JSON_THROW_ON_ERROR),
                'new_value' => json_encode($summary, JSON_THROW_ON_ERROR),
            ])) {
                throw new RuntimeException('Could not record the Google profile sync.');
            }
            $now = gmdate('Y-m-d H:i:s');
            $updated = $summary + ['sync_status' => 'synced', 'last_sync_at' => $now, 'updated_at' => $now, 'sync_error' => null];
            $db->table('businesses')->where('id', $business['id'])->update($updated);
            $db->table('business_profile_snapshots')->upsert([
                'business_id' => $business['id'],
                'profile' => json_encode([
                    'fields' => $next,
                    'attributes_known' => $knownAttributes || $attributes !== null,
                    'hours_baseline_checked' => $hoursBaselineChecked,
                ], JSON_THROW_ON_ERROR),
                'captured_at' => sprintf('%.6F', $capturedAt),
            ]);
            if (!$db->transComplete()) {
                throw new RuntimeException('Could not save the Google profile snapshot.');
            }
            return array_replace($current, $updated);
        } catch (Throwable $error) {
            $db->transRollback();
            $db->resetTransStatus();
            throw $error;
        }
    }

    private function recoverHours(array $business, array $status, array $changes): array
    {
        $recovered = [];
        $complete = true;
        $history = db_connect()->table('change_history')
            ->where('business_id', $business['id'])->where('google_account_id', $business['google_account_id']);
        foreach (self::HOURS_FIELDS as $field => $googleField) {
            $metadata = $status['extendedFieldData'][$googleField] ?? [];
            $stage = $metadata['lastEditLifecycleStage'] ?? '';
            if (in_array($stage, ['EDIT_LIFECYCLE_STAGE_PENDING', 'EDIT_LIFECYCLE_STAGE_DRAFT'], true)) {
                $complete = false;
                continue;
            }
            if (isset($changes[$field]) || $stage !== 'EDIT_LIFECYCLE_STAGE_ACCEPTED'
                || ($metadata['source'] ?? '') !== 'SOURCE_UI') {
                continue;
            }
            $edited = strtotime($metadata['updateTime'] ?? '');
            if ($edited === false) continue;
            $time = gmdate('Y-m-d H:i:s', $edited);
            $hadEarlierSync = (clone $history)->whereIn('action_type', ['profile_synced', 'scheduled_sync'])
                ->where('status', 'success')->where('created_at <', $time)->countAllResults() > 0;
            $alreadyLogged = (clone $history)->where('action_type', self::NOTIFICATION)->where('field_name', $field)
                ->where('created_at >=', $time)->countAllResults() > 0;
            if ($hadEarlierSync && !$alreadyLogged) {
                $recovered[$field] = [null, $status['locationSeenByConsumers'][$field] ?? null];
            }
        }
        return [$recovered, $complete];
    }

    private static function baseline(array $business): array
    {
        // Existing installations only know these previously cached business fields.
        $map = ['title' => 'location_name', 'description' => 'profile_description', 'primaryCategory' => 'primary_category',
            'primaryPhone' => 'phone_number', 'websiteUri' => 'website_url', 'address_line1' => 'address_line1',
            'address_line2' => 'address_line2', 'city' => 'city', 'state' => 'state', 'country' => 'country',
            'postal_code' => 'postal_code'];
        $baseline = [];
        foreach ($map as $field => $column) $baseline[$field] = $business[$column] ?? null;
        return $baseline;
    }

    private static function fields(array $profile): array
    {
        $address = $profile['storefrontAddress'] ?? [];
        $lines = $address['addressLines'] ?? [];
        $categories = $profile['categories'] ?? [];
        return [
            'title' => $profile['title'],
            'description' => $profile['profile']['description'] ?? null,
            'openingDate' => $profile['openInfo']['openingDate'] ?? null,
            'status' => $profile['openInfo']['status'] ?? null,
            'primaryCategory' => $categories['primaryCategory']['displayName'] ?? $categories['primaryCategory']['name'] ?? null,
            'additionalCategories' => array_map(static fn ($category) => $category['displayName'] ?? $category['name'] ?? '',
                $categories['additionalCategories'] ?? []),
            'primaryPhone' => $profile['phoneNumbers']['primaryPhone'] ?? null,
            'additionalPhones' => $profile['phoneNumbers']['additionalPhones'] ?? [],
            'websiteUri' => $profile['websiteUri'] ?? null,
            'address_line1' => $lines[0] ?? null, 'address_line2' => $lines[1] ?? null,
            'additionalAddressLines' => array_slice($lines, 2),
            'city' => $address['locality'] ?? null, 'state' => $address['administrativeArea'] ?? null,
            'country' => $address['regionCode'] ?? null, 'postal_code' => $address['postalCode'] ?? null,
            'sublocality' => $address['sublocality'] ?? null,
            'serviceArea' => $profile['serviceArea'] ?? null, 'latlng' => $profile['latlng'] ?? null,
            'regularHours' => $profile['regularHours'] ?? null, 'specialHours' => $profile['specialHours'] ?? null,
            'moreHours' => $profile['moreHours'] ?? [],
        ];
    }

    private static function attributes(array $attributes): array
    {
        $values = [];
        foreach ($attributes as $row) {
            $name = $row['name'] ?? '';
            if (!preg_match('#^attributes/[a-z0-9_]+$#D', $name)) continue;
            $value = $row['repeatedEnumValue'] ?? $row['uriValues'] ?? $row['values'] ?? null;
            if (is_array($value) && array_is_list($value) && count($value) === 1) $value = $value[0];
            $values[$name] = $value;
        }
        return $values;
    }

    private static function changes(array $prior, array $next, bool $knownProfile, bool $knownAttributes): array
    {
        $changes = [];
        foreach (array_unique([...array_keys($prior), ...array_keys($next)]) as $field) {
            $known = str_starts_with($field, 'attributes/') ? $knownAttributes : $knownProfile;
            if (!$known && !array_key_exists($field, $prior)) continue;
            $before = $prior[$field] ?? null;
            $after = $next[$field] ?? null;
            $sortLists = str_starts_with($field, 'attributes/') || in_array($field,
                ['additionalCategories', 'additionalPhones', 'serviceArea', 'regularHours', 'specialHours', 'moreHours'], true);
            if (self::canonical($before, $sortLists) !== self::canonical($after, $sortLists)) {
                $changes[$field] = [$before, $after];
            }
        }
        return $changes;
    }

    private static function canonical(mixed $value, bool $sortLists): mixed
    {
        if ($value === '' || $value === []) return null;
        if (!is_array($value)) return $value;
        if (array_is_list($value)) {
            $value = array_map(static fn ($item) => self::canonical($item, $sortLists), $value);
            if ($sortLists) usort($value, static fn ($left, $right) => json_encode($left) <=> json_encode($right));
            return $value;
        }
        ksort($value);
        return array_map(static fn ($item) => self::canonical($item, $sortLists), $value);
    }
}
