<?php

// Checks workspace isolation for audit history and persists individual Google confirmation outcomes.
namespace Tests\Feature;

use App\Models\ChangeHistoryModel;
use App\Services\GoogleAuthService;
use App\Services\LiveBusinessProfile;
use App\Services\ProfileEditConfirmation;
use CodeIgniter\HTTP\CURLRequest;
use Tests\Support\WorkspaceFeatureCase;

final class ChangeHistoryEndpointTest extends WorkspaceFeatureCase
{
    public function testOnlyOwnedAuditEntriesAreVisible(): void
    {
        self::assertTrue(model(ChangeHistoryModel::class)->record([
            'business_id' => $this->businessId, 'google_account_id' => $this->accountId,
            'action_type' => 'profile_synced', 'entity_type' => 'business', 'status' => 'success',
            'previous_value' => 'old', 'new_value' => 'new',
        ]));
        $items = $this->data($this->request('GET', 'change-history'));
        self::assertCount(1, $items);
        self::assertSame('new', $items[0]['new_value']);
        self::assertSame([], $this->data($this->request('GET', 'change-history', [], 'another-owner')));
    }

    public function testSyncConfirmsOnlyFieldsGoogleReportsLive(): void
    {
        $business = [
            'id' => $this->businessId, 'google_account_id' => $this->accountId, 'google_location_id' => 'locations/123',
        ];
        $confirmation = new ProfileEditConfirmation();
        $confirmation->record($business, [
            'title' => ['path' => 'title', 'before' => 'Old name', 'expected' => 'New name'],
            'websiteUri' => ['path' => 'websiteUri', 'before' => 'https://old.example.test', 'expected' => 'https://new.example.test'],
        ], '2026-12-09 06:00:00');
        $before = array_column($this->data($this->request('GET', 'change-history')), null, 'field_name');
        self::assertSame('pending', $before['title']['status']);
        self::assertArrayNotHasKey('google_confirmation', $before['title']);

        $http = $this->createMock(CURLRequest::class);
        $http->expects(self::once())->method('request')
            ->with('GET', 'https://mybusinessbusinessinformation.googleapis.com/v1alpha/locations/123:getExtended')
            ->willReturn(single_service('response')->setJSON([
                'locationSeenByConsumers' => ['name' => 'locations/123', 'title' => 'New name',
                    'websiteUri' => 'https://old.example.test'],
                'extendedFieldData' => [
                    'title' => ['lastEditLifecycleStage' => 'EDIT_LIFECYCLE_STAGE_ACCEPTED'],
                    'website_uri' => ['lastEditLifecycleStage' => 'EDIT_LIFECYCLE_STAGE_PENDING'],
                ],
            ]));
        config('Encryption')->key = random_bytes(32);
        $client = new LiveBusinessProfile(['token_expires_at' => gmdate('c', time() + 3600),
            'access_token' => (new GoogleAuthService())->encryptToken('fixture-token')], $http);
        $confirmation->reconcile($client, $business);

        $after = array_column($this->data($this->request('GET', 'change-history')), null, 'field_name');
        self::assertSame('success', $after['title']['status']);
        self::assertNotEmpty($after['title']['confirmed_at']);
        self::assertSame('pending', $after['websiteUri']['status']);
        self::assertNull($after['websiteUri']['confirmed_at']);
    }
}
