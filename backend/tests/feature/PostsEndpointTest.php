<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature tests for Posts API and Multi-Location Scheduling.
 *
 * @internal
 */
final class PostsEndpointTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /**
     * Test GET /api/v1/posts returns list of posts.
     */
    public function testListPostsReturnsArray(): void
    {
        $result = $this->call('GET', 'api/v1/posts');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertIsArray($body['data']);
    }

    /**
     * Test POST /api/v1/posts schedules post across target locations.
     */
    public function testCreateAndScheduleMultiLocationPost(): void
    {
        $payload = [
            'summary'             => 'Special Summer Dental Checkup: 20% off comprehensive cleaning this month only!',
            'call_to_action_type' => 'BOOK',
            'call_to_action_url'  => 'https://downtowndentalcare-demo.com/book',
            'media_type'          => 'PHOTO',
            'media_url'           => 'https://images.unsplash.com/photo-1629909613654-28e377c37b09',
            'scheduled_at'        => date('Y-m-d H:i:s', strtotime('+2 days')),
            'business_ids'        => [1],
        ];

        $result = $this->withBody(json_encode($payload))
            ->call('POST', 'api/v1/posts');

        $result->assertStatus(201);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertSame('scheduled', $body['data']['status']);
        $this->assertNotEmpty($body['data']['destinations']);
        $this->assertSame(1, (int) $body['data']['destinations'][0]['business_id']);
        $this->assertSame('pending', $body['data']['destinations'][0]['status']);
    }

    /**
     * Test POST /api/v1/posts/:id/publish-now dispatches post to destinations.
     */
    public function testPublishPostNow(): void
    {
        // First create a post
        $payload = [
            'summary'      => 'Holiday Hours Announcement: We will be open special hours this weekend.',
            'media_type'   => 'NONE',
            'business_ids' => [1],
        ];

        $createRes = $this->withBody(json_encode($payload))
            ->call('POST', 'api/v1/posts');

        $createRes->assertStatus(201);
        $createBody = json_decode($createRes->getJSON(), true);
        $postId     = $createBody['data']['id'];

        // Now publish now
        $publishRes = $this->call('POST', "api/v1/posts/{$postId}/publish-now");

        $publishRes->assertStatus(200);

        $publishBody = json_decode($publishRes->getJSON(), true);
        $this->assertTrue($publishBody['success']);
        $this->assertSame('published', $publishBody['data']['status']);
        $this->assertSame('published', $publishBody['data']['destinations'][0]['status']);
        $this->assertNotEmpty($publishBody['data']['destinations'][0]['google_post_id']);
    }

    /**
     * Test DELETE /api/v1/posts/:id deletes post and destinations.
     */
    public function testDeletePost(): void
    {
        // Create post to delete
        $payload = [
            'summary'      => 'Draft post to be deleted shortly.',
            'media_type'   => 'NONE',
            'business_ids' => [1],
        ];

        $createRes = $this->withBody(json_encode($payload))
            ->call('POST', 'api/v1/posts');

        $createBody = json_decode($createRes->getJSON(), true);
        $postId     = $createBody['data']['id'];

        $deleteRes = $this->call('DELETE', "api/v1/posts/{$postId}");
        $deleteRes->assertStatus(200);

        $deleteBody = json_decode($deleteRes->getJSON(), true);
        $this->assertTrue($deleteBody['success']);
    }
}
