<?php

// Checks workspace review visibility and the rules around reply endpoints.
namespace Tests\Feature;

use Tests\Support\WorkspaceFeatureCase;

final class ReviewsEndpointTest extends WorkspaceFeatureCase
{
    public function testPhotoEvidenceUsesOneMatchingTemplateWithoutAutomaticPublishing(): void
    {
        $reviews = [];
        foreach ([1, 2, 3, 4, 5] as $rating) {
            $this->fixtureDb->table('reviews')->insert([
                'business_id' => $this->businessId, 'google_review_id' => 'fixture-' . $rating,
                'reviewer_name' => 'Fixture', 'star_rating' => $rating,
                'review_created_at' => gmdate('Y-m-d H:i:s'), 'reply_status' => 'unanswered',
            ]);
            $reviews[$rating] = (int) $this->fixtureDb->insertID();
        }
        $rows = $this->data($this->request('GET', 'reviews'));
        self::assertCount(5, $rows);
        self::assertSame([], $this->data($this->request('GET', 'reviews', [], 'another-owner')));
        $this->data($this->request('PUT', 'review-rules', ['rules' => [[
            'id' => 'photo-only', 'name' => 'Photo without text', 'ratings' => [3, 4, 5],
            'text' => 'without', 'photo' => 'with', 'action' => 'template', 'template' => 'Thanks for sharing your photo.',
        ]]]));
        $path = 'reviews/' . $reviews[3] . '/photo';
        $this->request('PUT', $path, ['photo_present' => true], 'another-owner')->assertStatus(404);
        $unknown = $this->data($this->request('PUT', $path, ['photo_present' => null]));
        self::assertNull($unknown['suggested_reply']);
        $known = $this->data($this->request('PUT', $path, ['photo_present' => true]));
        self::assertSame('Thanks for sharing your photo.', $known['suggested_reply']);
        $stored = $this->fixtureDb->table('reviews')->where('id', $reviews[3])->get()->getRowArray();
        self::assertSame('unanswered', $stored['reply_status']);
        $this->request('POST', 'reviews/' . $reviews[5] . '/reply', ['reply_comment' => 'Thanks.'], 'another-owner')
            ->assertStatus(404);
    }
}
