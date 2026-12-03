<?php
namespace Tests\Feature;

use App\Models\ChangeHistoryModel;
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
}
