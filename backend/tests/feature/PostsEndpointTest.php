<?php

// Checks drafting, scheduling, time zones, editing, and isolation without publishing to Google.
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

    public function testStoresOffsetScheduleAsUtcAndRejectsImpossibleDates(): void
    {
        $instant = (new \DateTimeImmutable('+2 hours'))->setTimezone(new \DateTimeZone('Asia/Kolkata'));
        $body = ['summary' => 'Scheduled update', 'business_ids' => [$this->businessId]];
        $created = $this->data($this->request('POST', 'posts', $body + [
            'scheduled_at' => $instant->format(DATE_ATOM),
        ]), 201);
        self::assertSame($instant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            $created['scheduled_at']);
        $this->request('POST', 'posts', $body + ['scheduled_at' => '2099-02-30T12:00:00+05:30'])
            ->assertStatus(422);
    }

    public function testSchedulesInAChosenUserTimeZone(): void
    {
        $local = (new \DateTimeImmutable('+2 hours', new \DateTimeZone('Asia/Kolkata')))->format('Y-m-d\TH:i');
        $created = $this->data($this->request('POST', 'posts', [
            'summary' => 'Local time update', 'business_ids' => [$this->businessId],
            'scheduled_local_time' => $local, 'schedule_timezone' => 'Asia/Kolkata',
        ]), 201);
        $expected = (new \DateTimeImmutable($local . ':00+05:30'))->setTimezone(new \DateTimeZone('UTC'));
        self::assertSame($expected->format('Y-m-d H:i:s'), $created['scheduled_at']);
        self::assertSame('Asia/Kolkata', json_decode($created['post_details'], true)['schedule_timezone']);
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

    public function testEditsAnOwnedDraftAndReplacesItsDestinations(): void
    {
        $second = $this->addBusiness('Second location');
        $draft = $this->data($this->request('POST', 'posts', [
            'summary' => 'Original update', 'business_ids' => [$this->businessId],
        ]), 201);
        $path = 'posts/' . $draft['id'];
        $input = [
            'topic_type' => 'EVENT', 'summary' => 'Updated draft', 'business_ids' => [$second],
            'event_title' => 'Open house', 'event_start' => '2030-01-01', 'event_end' => '2030-01-01',
        ];
        $this->request('PUT', $path, $input, 'another-owner')->assertStatus(404);
        $updated = $this->data($this->request('PUT', $path, $input));
        self::assertSame('Updated draft', $updated['summary']);
        self::assertSame('EVENT', json_decode($updated['post_details'], true)['topic_type']);
        self::assertSame([$second], array_map('intval', array_column($updated['destinations'], 'business_id')));
        $this->request('DELETE', $path)->assertStatus(200);
        $this->request('PUT', $path, $input)->assertStatus(409);
    }

    public function testUnauthorizedLocationsAreRejected(): void
    {
        $this->request('POST', 'posts', ['summary' => 'Weekend hours', 'business_ids' => [$this->businessId]],
            'another-owner')->assertStatus(404);
    }
}
