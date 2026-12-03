<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Feature tests for Reviews API and AI Automation Engine.
 *
 * @internal
 */
final class ReviewsEndpointTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /**
     * Test GET /api/v1/reviews returns list with AI eligibility.
     */
    public function testListReviewsReturnsArray(): void
    {
        $result = $this->call('GET', 'api/v1/reviews');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertIsArray($body['data']);
        $this->assertNotEmpty($body['data']);

        // Check first item structure
        $first = $body['data'][0];
        $this->assertArrayHasKey('star_rating', $first);
        $this->assertArrayHasKey('ai_eligible', $first);
        $this->assertArrayHasKey('reviewer_name', $first);
    }

    /**
     * Test GET /api/v1/reviews?star_rating=5 filters correctly.
     */
    public function testListReviewsFiltersByStarRating(): void
    {
        $result = $this->call('GET', 'api/v1/reviews?star_rating=5');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        foreach ($body['data'] as $review) {
            $this->assertSame(5, (int) $review['star_rating']);
            $this->assertTrue($review['ai_eligible'], '5-star reviews must be AI eligible');
        }
    }

    /**
     * Test POST /api/v1/reviews/:id/reply submits manual reply.
     */
    public function testManualReviewReply(): void
    {
        $replyPayload = [
            'reply_comment' => 'Thank you for visiting us, we look forward to seeing you again!',
        ];

        $result = $this->withBody(json_encode($replyPayload))
            ->call('POST', 'api/v1/reviews/1/reply');

        $result->assertStatus(200);

        $json = $result->getJSON();
        $body = json_decode($json, true);

        $this->assertTrue($body['success']);
        $this->assertSame('replied', $body['data']['reply_status']);
        $this->assertSame($replyPayload['reply_comment'], $body['data']['reply_comment']);
    }

    /**
     * HARD ENFORCEMENT TEST:
     * 1-star, 2-star, and 3-star reviews must be strictly REJECTED by AI automation.
     */
    public function testAiAutomationStrictlyRejects123StarReviews(): void
    {
        $rejectedRatings = [1, 2, 3];

        foreach ($rejectedRatings as $stars) {
            $payload = [
                'star_rating'   => $stars,
                'comment'       => 'Not satisfied with the service.',
                'reviewer_name' => 'Unhappy Customer',
                'dry_run'       => true,
            ];

            $result = $this->withBody(json_encode($payload))
                ->call('POST', 'api/v1/reviews/automate-test');

            $result->assertStatus(422);

            $json = $result->getJSON();
            $body = json_decode($json, true);

            $this->assertFalse($body['success']);
            $this->assertFalse($body['eligible']);
            $this->assertSame($stars, $body['star_rating']);
            $this->assertStringContainsString('strictly prohibited', $body['message']);
            $this->assertSame('BLOCKED', $body['data']['action']);
        }
    }

    /**
     * ACCEPTANCE TEST:
     * 4-star and 5-star reviews are eligible and generate polite appreciation replies.
     */
    public function testAiAutomationAccepts4And5StarReviews(): void
    {
        $acceptedRatings = [4, 5];

        foreach ($acceptedRatings as $stars) {
            $payload = [
                'star_rating'   => $stars,
                'comment'       => 'Wonderful experience and great professionals!',
                'reviewer_name' => 'Happy Customer',
                'dry_run'       => true,
            ];

            $result = $this->withBody(json_encode($payload))
                ->call('POST', 'api/v1/reviews/automate-test');

            $result->assertStatus(200);

            $json = $result->getJSON();
            $body = json_decode($json, true);

            $this->assertTrue($body['success']);
            $this->assertTrue($body['eligible']);
            $this->assertSame($stars, $body['star_rating']);
            $this->assertNotEmpty($body['data']['generated_reply']);
            $this->assertTrue($body['dry_run']);
        }
    }
}
