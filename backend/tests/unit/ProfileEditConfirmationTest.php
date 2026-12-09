<?php

// Tests Google edit confirmation decisions without calling Google.

namespace Tests\Unit;

use App\Services\ProfileEditConfirmation;
use CodeIgniter\Test\CIUnitTestCase;

final class ProfileEditConfirmationTest extends CIUnitTestCase
{
    public function testRequiresLiveValueAndKeepsGooglePendingEditsPending(): void
    {
        $target = ['path' => 'phoneNumbers.primaryPhone', 'expected' => '+91 555 0101'];
        $snapshot = [
            'locationSeenByConsumers' => ['name' => 'locations/12', 'phoneNumbers' => ['primaryPhone' => '+91 555 0101']],
            'extendedFieldData' => ['phone_numbers' => ['lastEditLifecycleStage' => 'EDIT_LIFECYCLE_STAGE_PENDING']],
        ];
        self::assertNull(ProfileEditConfirmation::outcome($snapshot, $target, '2026-12-09 06:00:00'));

        $snapshot['extendedFieldData']['phone_numbers']['lastEditLifecycleStage'] = 'EDIT_LIFECYCLE_STAGE_ACCEPTED';
        self::assertSame('success', ProfileEditConfirmation::outcome($snapshot, $target, '2026-12-09 06:00:00')['status']);

        $snapshot['locationSeenByConsumers']['phoneNumbers']['primaryPhone'] = '+91 555 0110';
        self::assertNull(ProfileEditConfirmation::outcome($snapshot, $target, '2026-12-09 06:00:00'));
    }

    public function testExplicitRejectionIncludesReasonAndSkipsOlderOrUnrelatedChanges(): void
    {
        $target = ['path' => 'title', 'expected' => 'New name'];
        $snapshot = ['extendedFieldData' => ['title' => [
            'lastEditLifecycleStage' => 'EDIT_LIFECYCLE_STAGE_REJECTED',
            'source' => 'SOURCE_API', 'updateTime' => '2026-12-09T06:01:00Z', 'rejectionReason' => 'MISREPRESENTATION',
        ]]];
        $outcome = ProfileEditConfirmation::outcome($snapshot, $target, '2026-12-09 06:00:00');
        self::assertSame('failed', $outcome['status']);
        self::assertStringContainsString('misrepresentation', $outcome['error_details']);
        self::assertNull(ProfileEditConfirmation::outcome($snapshot, $target, '2026-12-09 06:00:00', false));
        self::assertNull(ProfileEditConfirmation::outcome($snapshot, $target, '2026-12-09 06:02:00'));
    }

    public function testTracksOnlyChangedPhoneAndCategorySubfields(): void
    {
        $current = ['phoneNumbers' => ['primaryPhone' => '111', 'additionalPhones' => ['222']],
            'categories' => ['primaryCategory' => ['name' => 'categories/gcid:shop', 'displayName' => 'Shop']]];
        $patch = ['phoneNumbers' => ['primaryPhone' => '333', 'additionalPhones' => ['222']],
            'categories' => ['primaryCategory' => ['name' => 'gcid:shop'], 'additionalCategories' => []]];
        $edits = ProfileEditConfirmation::locationEdits(['phoneNumbers' => [], 'categories' => []], $current, $patch);
        self::assertSame(['primaryPhone'], array_keys($edits));
        self::assertSame('phoneNumbers.primaryPhone', $edits['primaryPhone']['path']);
    }

    public function testConfirmsAnAttributeFromConsumerData(): void
    {
        $attribute = ['name' => 'attributes/has_wifi', 'values' => [true]];
        $snapshot = ['attributes/has_wifi' => ['attributeSeenByConsumers' => $attribute + ['valueType' => 'BOOL']]];
        $target = ['path' => 'attributes/has_wifi', 'expected' => $attribute];
        self::assertSame('success', ProfileEditConfirmation::outcome($snapshot, $target, '2026-12-09 06:00:00')['status']);
        self::assertNull(ProfileEditConfirmation::outcome([], $target, '2026-12-09 06:00:00'));
    }
}
