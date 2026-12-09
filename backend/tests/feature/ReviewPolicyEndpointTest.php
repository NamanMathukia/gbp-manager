<?php

// Checks reply policy validation, per-rating behavior, and automatic publishing authorization.
namespace Tests\Feature;

use Tests\Support\WorkspaceFeatureCase;

final class ReviewPolicyEndpointTest extends WorkspaceFeatureCase
{
    public function testTemplatePreviewUsesExactTextAndDoesNotPublish(): void
    {
        $review = $this->insertReview(4);
        $text = "Thank you for visiting!  We appreciate your feedback.";
        $stored = $this->data($this->request('PUT', 'review-policies/4', [
            'mode' => 'template', 'delivery' => 'review', 'template' => $text,
        ]));
        self::assertSame($text, $stored['template']);
        $preview = $this->data($this->request('POST', 'reviews/automate-test', ['review_id' => $review]));
        self::assertSame($text, $preview['draft']);
        self::assertTrue($preview['dry_run']);
        $unchanged = $this->fixtureDb->table('reviews')->where('id', $review)->get()->getRowArray();
        self::assertSame('unanswered', $unchanged['reply_status']);
    }

    public function testAiAndFixedTemplateAreMutuallyExclusiveAndOwnerScoped(): void
    {
        $this->data($this->request('PUT', 'review-policies/5', [
            'mode' => 'template', 'delivery' => 'review', 'template' => 'Thanks!',
        ]));
        $ai = $this->data($this->request('PUT', 'review-policies/5', [
            'mode' => 'ai', 'delivery' => 'review', 'template' => 'This stale text must be cleared.',
        ]));
        self::assertSame('ai', $ai['mode']);
        self::assertNull($ai['template']);
        $other = $this->data($this->request('GET', 'review-policies', [], $this->owner . '-other'));
        self::assertSame('manual', $other['policies'][1]['mode']);
        self::assertFalse($other['live_automatic_available']);
    }

    public function testAutomaticDeliveryRequiresExplicitConsentAndRejectsLowRatings(): void
    {
        $policy = ['mode' => 'template', 'delivery' => 'automatic', 'template' => 'Thanks!'];
        $this->request('PUT', 'review-policies/5', $policy)->assertStatus(422);
        $this->request('PUT', 'review-policies/3', $policy + ['automatic_consent' => true])->assertStatus(422);
        $enabled = $this->data($this->request('PUT', 'review-policies/5', $policy + ['automatic_consent' => true]));
        self::assertNotEmpty($enabled['automatic_from']);
        $policy['mode'] = 'ai';
        $this->request('PUT', 'review-policies/5', $policy)->assertStatus(422);
        $this->data($this->request('PUT', 'review-policies/5', ['mode' => 'manual', 'delivery' => 'review']));
        $this->request('POST', 'reviews/automate-test', ['review_id' => $this->insertReview(5)])->assertStatus(409);
    }

    private function insertReview(int $stars): int
    {
        $this->fixtureDb->table('reviews')->insert([
            'business_id' => $this->businessId, 'google_review_id' => 'local-fixture-review',
            'reviewer_name' => 'Fixture', 'star_rating' => $stars, 'review_created_at' => gmdate('Y-m-d H:i:s'),
            'reply_status' => 'unanswered',
        ]);
        return (int) $this->fixtureDb->insertID();
    }
}
