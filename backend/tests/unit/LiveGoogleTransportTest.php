<?php
namespace Tests\Unit;

use App\Services\GoogleAuthService;
use App\Services\LiveBusinessProfile;
use App\Services\ReviewDraft;
use CodeIgniter\HTTP\CURLRequest;
use CodeIgniter\Test\CIUnitTestCase;

final class LiveGoogleTransportTest extends CIUnitTestCase
{
    public function testUpdatesUseAFieldMaskAndReadBackTheLocation(): void
    {
        $http = $this->createMock(CURLRequest::class);
        $calls = [];
        $http->expects(self::exactly(2))->method('request')->willReturnCallback(
            static function ($method, $url, $options) use (&$calls) {
                $calls[] = [$method, $url, $options];
                return single_service('response')->setJSON(['name' => 'locations/123', 'title' => 'New title',
                    'phoneNumbers' => ['primaryPhone' => '+91 22 1234 5678']]);
            }
        );

        $result = $this->client($http)->patchLocation($this->business(), [
            'location_name' => 'New title', 'phone_number' => '+91 22 1234 5678',
        ]);
        self::assertSame('PATCH', $calls[0][0]);
        self::assertStringEndsWith('/v1/locations/123', $calls[0][1]);
        self::assertSame('title,phoneNumbers.primaryPhone', $calls[0][2]['query']['updateMask']);
        self::assertSame(['primaryPhone' => '+91 22 1234 5678'], $calls[0][2]['json']['phoneNumbers']);
        self::assertSame('GET', $calls[1][0]);
        self::assertSame('New title', $result['location_name']);
    }

    public function testRepliesAndPostsUseTheImportedParentAndGoogleResponse(): void
    {
        $http = $this->createMock(CURLRequest::class);
        $calls = [];
        $http->expects(self::exactly(2))->method('request')->willReturnCallback(
            static function ($method, $url, $options) use (&$calls) {
                $calls[] = [$method, $url, $options];
                return single_service('response')->setJSON($method === 'PUT' ? ['comment' => 'Thanks!']
                    : ['name' => 'accounts/456/locations/123/localPosts/789']);
            }
        );
        $google = $this->client($http);
        self::assertSame('Thanks!', $google->reply($this->business(), 'review-1', 'Thanks!')['comment']);
        $id = $google->publish($this->business(), ['summary' => 'Weekend hours', 'media_type' => 'PHOTO',
            'media_url' => 'https://example.test/photo.jpg', 'call_to_action_type' => 'NONE']);
        self::assertSame('accounts/456/locations/123/localPosts/789', $id);
        self::assertStringEndsWith('/accounts/456/locations/123/reviews/review-1/reply', $calls[0][1]);
        self::assertSame('POST', $calls[1][0]);
        self::assertSame('PHOTO', $calls[1][2]['json']['media'][0]['mediaFormat']);
    }

    public function testDraftGeneratorBlocksLowRatingsBeforeCallingAProvider(): void
    {
        foreach ([1, 2, 3] as $rating) {
            try {
                (new ReviewDraft())->generate($rating);
                self::fail('Draft was generated for a low review rating.');
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('4- and 5-star', $error->getMessage());
            }
        }
    }

    public function testAttributeMetadataUsesLocationWithoutIncompatibleParameters(): void
    {
        $http = $this->createMock(CURLRequest::class);
        $calls = [];
        $http->expects(self::exactly(3))->method('request')->willReturnCallback(
            static function ($method, $url, $options) use (&$calls) {
                $calls[] = [$method, $url, $options['query']];
                return single_service('response')->setJSON(match (count($calls)) {
                    1 => ['attributes' => [['name' => 'attributes/has_parking', 'values' => [true]]]],
                    2 => ['nextPageToken' => 'second', 'attributeMetadata' => []],
                    default => ['attributeMetadata' => [['parent' => 'attributes/has_parking', 'valueType' => 'BOOL']]],
                });
            }
        );
        $rows = $this->client($http)->profileAttributes($this->business());
        self::assertSame(['parent' => 'locations/123', 'pageSize' => 100], $calls[1][2]);
        self::assertSame($calls[1][2] + ['pageToken' => 'second'], $calls[2][2]);
        self::assertTrue($rows[0]['value']);
    }

    private function client(CURLRequest $http): LiveBusinessProfile
    {
        config('Encryption')->key = random_bytes(32);
        return new LiveBusinessProfile(['token_expires_at' => gmdate('c', time() + 3600),
            'access_token' => (new GoogleAuthService())->encryptToken('test-token')], $http);
    }

    private function business(): array
    {
        return ['google_parent' => 'accounts/456', 'google_location_id' => 'locations/123'];
    }
}
