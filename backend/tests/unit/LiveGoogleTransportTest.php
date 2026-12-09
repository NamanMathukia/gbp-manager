<?php

// Asserts the Google HTTP paths, masks, and media payloads using a mocked transport.
namespace Tests\Unit;

use App\Services\GoogleAuthService;
use App\Services\LiveBusinessProfile;
use App\Services\LocalPostContent;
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
        self::assertSame([['mediaFormat' => 'PHOTO', 'sourceUrl' => 'https://example.test/photo.jpg']], $calls[1][2]['json']['media']);
    }

    public function testGooglePostListEditAndDeleteUseTheSelectedLocation(): void
    {
        $http = $this->createMock(CURLRequest::class);
        $calls = [];
        $http->expects(self::exactly(3))->method('request')->willReturnCallback(
            static function ($method, $url, $options) use (&$calls) {
                $calls[] = [$method, $url, $options];
                return $method === 'DELETE' ? single_service('response')->setStatusCode(204)
                    : single_service('response')->setJSON($method === 'GET' ? ['nextPageToken' => 'third'] : ['summary' => 'Updated']);
            }
        );

        $google = $this->client($http);
        self::assertSame('third', $google->localPosts($this->business(), 'second')['nextPageToken']);
        self::assertSame('Updated', $google->updateLocalPost($this->business(), '789', ['summary' => 'Updated'])['summary']);
        $google->deleteLocalPost($this->business(), '789');
        self::assertSame(['GET', 'PATCH', 'DELETE'], array_column($calls, 0));
        self::assertSame('second', $calls[0][2]['query']['pageToken']);
        self::assertSame('summary', $calls[1][2]['query']['updateMask']);
        self::assertStringEndsWith('/accounts/456/locations/123/localPosts/789', $calls[2][1]);
    }

    public function testPostMediaViolationUsesPublicationErrorWithoutEchoingGooglePayload(): void
    {
        $http = $this->createMock(CURLRequest::class);
        $http->expects(self::once())->method('request')->willReturn(
            single_service('response')->setStatusCode(400)->setJSON(['error' => ['details' => [[
                '@type' => 'type.googleapis.com/google.rpc.BadRequest',
                'fieldViolations' => [['field' => 'media[0].source_url', 'description' => 'Private URL']],
            ]]]])
        );
        $this->expectException(\App\Services\BusinessProfileImportFailure::class);
        $this->expectExceptionMessage('Google rejected the post attachment (HTTP 400).');
        $this->client($http)->publish($this->business(), [
            'summary' => 'Weekend update', 'media_type' => 'PHOTO', 'media_url' => 'https://example.test/photo.jpg',
            'call_to_action_type' => 'NONE',
        ]);
    }

    public function testOfferPayloadUsesLocationDatesAndSourceUrl(): void
    {
        $details = LocalPostContent::details([
            'topic_type' => 'OFFER', 'event_title' => 'Summer sale', 'event_start' => '2030-06-01T09:30',
            'event_end' => '2030-06-02T18:00', 'coupon_code' => 'SUMMER',
        ]);
        $body = LocalPostContent::googleBody([
            'summary' => 'Sale', 'media_type' => 'VIDEO', 'media_url' => 'https://example.test/sale.mp4',
            'call_to_action_type' => 'LEARN_MORE',
        ], $details);
        self::assertSame('OFFER', $body['topicType']);
        self::assertSame(['year' => 2030, 'month' => 6, 'day' => 1], $body['event']['schedule']['startDate']);
        self::assertSame(['hours' => 9, 'minutes' => 30], $body['event']['schedule']['startTime']);
        self::assertSame(['couponCode' => 'SUMMER'], $body['offer']);
        self::assertSame([['mediaFormat' => 'VIDEO', 'sourceUrl' => 'https://example.test/sale.mp4']], $body['media']);
        self::assertArrayNotHasKey('callToAction', $body);
    }

    public function testAllDayEventSendsCompleteLocationTimeInterval(): void
    {
        $details = LocalPostContent::details([
            'topic_type' => 'EVENT', 'event_title' => 'Open house',
            'event_start' => '2030-06-01', 'event_end' => '2030-06-01',
        ]);
        self::assertSame([
            'startDate' => ['year' => 2030, 'month' => 6, 'day' => 1],
            'startTime' => ['hours' => 0, 'minutes' => 0],
            'endDate' => ['year' => 2030, 'month' => 6, 'day' => 1],
            'endTime' => ['hours' => 23, 'minutes' => 59, 'seconds' => 59],
        ], $details['event']['schedule']);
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
