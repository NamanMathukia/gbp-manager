<?php

// Checks workspace review visibility and the rules around reply endpoints.
namespace Tests\Feature;

use Tests\Support\WorkspaceFeatureCase;

final class ReviewsEndpointTest extends WorkspaceFeatureCase
{
    public function testLowRatingDraftIsRejectedEvenWhenCallerLiesAboutRating(): void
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
        foreach ([1, 2, 3] as $rating) {
            $this->request('POST', 'reviews/automate-test', ['review_id' => $reviews[$rating], 'star_rating' => 5])
                ->assertStatus(422);
        }
        foreach ([4, 5] as $rating) {
            self::assertTrue(array_values(array_filter($rows, static fn ($row) => (int) $row['id'] === $reviews[$rating]))[0]['ai_eligible']);
        }
        $this->request('POST', 'reviews/' . $reviews[5] . '/reply', ['reply_comment' => 'Thanks.'], 'another-owner')
            ->assertStatus(404);
    }
}
