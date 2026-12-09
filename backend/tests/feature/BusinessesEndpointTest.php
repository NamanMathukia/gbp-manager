<?php

// Checks workspace business listing and access to business details.
namespace Tests\Feature;

use Tests\Support\WorkspaceFeatureCase;

final class BusinessesEndpointTest extends WorkspaceFeatureCase
{
    public function testListAndDetailOnlyExposeOwnedLocations(): void
    {
        $rows = $this->data($this->request('GET', 'businesses'));
        self::assertSame([$this->businessId], array_map('intval', array_column($rows, 'id')));
        $detail = $this->data($this->request('GET', 'businesses/' . $this->businessId));
        self::assertTrue($detail['capabilities']['phone_number']['write']);
        self::assertArrayNotHasKey('country', $detail['capabilities']);
        $this->request('GET', 'businesses/' . $this->businessId, [], 'another-owner')->assertStatus(404);
    }

    public function testUnsupportedProfileFieldsAreRejected(): void
    {
        $this->request('PUT', 'businesses/' . $this->businessId, ['country' => 'IN'])->assertStatus(422);
    }

    public function testSyncFailureIsRecordedInsteadOfPretendingAnUpdateSucceeded(): void
    {
        $this->request('POST', 'businesses/' . $this->businessId . '/sync')->assertStatus(502);
        $status = $this->data($this->request('GET', 'businesses/' . $this->businessId . '/sync-status'));
        self::assertSame('error', $status['sync_status']);
        self::assertNull($status['last_sync_at']);
        self::assertNotEmpty($status['sync_error']);
    }

    public function testPhotosRequireAnOwnedLocationAndAnActualUpload(): void
    {
        $path = 'businesses/' . $this->businessId . '/photos';
        $this->request('GET', $path, [], 'another-owner')->assertStatus(404);
        $this->request('POST', $path, [], 'another-owner')->assertStatus(404);
        $this->request('POST', $path)->assertStatus(422);
    }
}
