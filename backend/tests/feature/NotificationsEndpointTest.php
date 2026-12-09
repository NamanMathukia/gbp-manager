<?php

// Verifies per-field notifications, snapshot deduplication, and workspace access.
namespace Tests\Feature;

use App\Services\BusinessProfileSync;
use Tests\Support\WorkspaceFeatureCase;

final class NotificationsEndpointTest extends WorkspaceFeatureCase
{
    public function testDetectsChangesAgainstTheLastPullAndIgnoresUnchangedOrStaleResults(): void
    {
        $business = $this->fixtureDb->table('businesses')->where('id', $this->businessId)->get()->getRowArray();
        $profile = ['name' => $business['google_location_id'], 'title' => 'First title',
            'websiteUri' => 'https://first.example.test', 'openInfo' => ['status' => 'OPEN']];
        $service = new BusinessProfileSync();
        $service->store($business, $profile, null, 100, 'profile_synced');

        $first = $this->data($this->request('GET', 'notifications'));
        self::assertSame(['websiteUri', 'title'], array_column($first, 'field_name'));
        self::assertSame(['title' => $business['location_name']], json_decode($first[1]['previous_value'], true));

        $attributes = [['name' => 'attributes/has_wifi', 'values' => [true]]];
        $service->store($business, $profile, $attributes, 101, 'scheduled_sync');
        self::assertCount(2, $this->data($this->request('GET', 'notifications')));

        $newProfile = array_replace($profile, ['openInfo' => ['status' => 'CLOSED_TEMPORARILY']]);
        $service->store($business, $newProfile, null, 102, 'scheduled_sync');
        $service->store($business, $newProfile, $attributes, 103, 'scheduled_sync');
        $service->store($business, $profile, $attributes, 99, 'profile_synced');

        $items = $this->data($this->request('GET', 'notifications'));
        self::assertSame(['status', 'websiteUri', 'title'], array_column($items, 'field_name'));
        self::assertSame(['status' => 'OPEN'], json_decode($items[0]['previous_value'], true));
        self::assertSame(['status' => 'CLOSED_TEMPORARILY'], json_decode($items[0]['new_value'], true));

        $service->store($business, $newProfile, [], 104, 'scheduled_sync');
        $newest = $this->data($this->request('GET', 'notifications?limit=1'))[0];
        self::assertSame('attributes/has_wifi', $newest['field_name']);
        self::assertSame(['attributes/has_wifi' => true], json_decode($newest['previous_value'], true));
        self::assertSame($items[0]['id'], $this->data($this->request(
            'GET', 'notifications?limit=1&before_id=' . $newest['id'],
        ))[0]['id']);
        self::assertSame([], $this->data($this->request('GET', 'notifications', [], 'another-owner')));
    }

    public function testRecoversAnAcceptedGoogleHoursEditWhenTheFirstSnapshotAlreadyContainsIt(): void
    {
        $business = $this->fixtureDb->table('businesses')->where('id', $this->businessId)->get()->getRowArray();
        $hours = ['periods' => [['openDay' => 'MONDAY', 'openTime' => ['hours' => 9],
            'closeDay' => 'MONDAY', 'closeTime' => ['hours' => 17]]]];
        $profile = ['name' => $business['google_location_id'], 'title' => $business['location_name'], 'regularHours' => $hours];
        model(\App\Models\ChangeHistoryModel::class)->record([
            'business_id' => $this->businessId, 'google_account_id' => $this->accountId,
            'action_type' => 'profile_synced', 'entity_type' => 'business', 'status' => 'success',
            'created_at' => '2026-12-09 06:54:00',
        ]);
        $sync = new BusinessProfileSync();
        $sync->store($business, $profile, null, 100, 'profile_synced');
        self::assertSame([], $this->data($this->request('GET', 'notifications')));
        $snapshot = [
            'locationSeenByConsumers' => $profile,
            'extendedFieldData' => ['regular_hours' => ['source' => 'SOURCE_UI',
                'lastEditLifecycleStage' => 'EDIT_LIFECYCLE_STAGE_ACCEPTED', 'updateTime' => '2026-12-09T07:35:00Z']],
        ];
        $sync->store($business, $profile, null, 101, 'profile_synced', $snapshot);
        $sync->store($business, $profile, null, 102, 'profile_synced', $snapshot);
        $items = $this->data($this->request('GET', 'notifications'));
        self::assertCount(1, $items);
        self::assertSame('regularHours', $items[0]['field_name']);
        self::assertNull($items[0]['previous_value']);
        self::assertSame(['regularHours' => $hours], json_decode($items[0]['new_value'], true));
    }
}
