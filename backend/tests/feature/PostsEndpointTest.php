<?php
namespace Tests\Feature;

use Tests\Support\WorkspaceFeatureCase;

final class PostsEndpointTest extends WorkspaceFeatureCase
{
    public function testSchedulesAndCancelsMultiLocationPostWithinItsWorkspace(): void
    {
        $second = $this->addBusiness('Second location');
        $created = $this->data($this->request('POST', 'posts', [
            'summary' => 'Weekend hours', 'business_ids' => [$this->businessId, $second, $second],
            'scheduled_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600),
        ]), 201);
        self::assertSame('scheduled', $created['status']);
        self::assertCount(2, $created['destinations']);
        self::assertSame([], $this->data($this->request('GET', 'posts', [], 'another-owner')));
        $this->request('POST', 'posts/' . $created['id'] . '/publish-now', [], 'another-owner')->assertStatus(404);
        $this->request('DELETE', 'posts/' . $created['id'])->assertStatus(200);
        self::assertSame('cancelled', $this->data($this->request('GET', 'posts'))[0]['status']);
    }

    public function testFailedPublicationDoesNotCreateASimulatedGooglePostId(): void
    {
        $post = $this->data($this->request('POST', 'posts', [
            'summary' => 'Weekend hours', 'business_ids' => [$this->businessId],
        ]), 201);
        $published = $this->data($this->request('POST', 'posts/' . $post['id'] . '/publish-now'));
        self::assertSame('failed', $published['status']);
        self::assertSame('failed', $published['destinations'][0]['status']);
        self::assertNull($published['destinations'][0]['google_post_id']);
    }

    public function testUnauthorizedLocationsAreRejected(): void
    {
        $this->request('POST', 'posts', ['summary' => 'Weekend hours', 'business_ids' => [$this->businessId]],
            'another-owner')->assertStatus(404);
    }
}
