<?php

// Verifies automatic reply eligibility against independent fixtures for every star rating.

namespace Tests\Unit;

use App\Models\ReviewModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Verifies the mandatory Review Automation Business Rule:
 *
 * Rule:
 * - AI automated responses are strictly allowed ONLY for 4-star and 5-star reviews.
 * - Reviews rated 1, 2, or 3 stars must NEVER be automatically replied to under any condition.
 *
 * @internal
 */
final class ReviewAutomationEligibilityTest extends CIUnitTestCase
{
    /**
     * Rating 1 must never be automated.
     */
    public function testOneStarReviewIsDisallowed(): void
    {
        $this->assertFalse(
            ReviewModel::isEligibleForAiAutomation(1),
            '1-star review must NEVER be eligible for AI automation.'
        );
    }

    /**
     * Rating 2 must never be automated.
     */
    public function testTwoStarReviewIsDisallowed(): void
    {
        $this->assertFalse(
            ReviewModel::isEligibleForAiAutomation(2),
            '2-star review must NEVER be eligible for AI automation.'
        );
    }

    /**
     * Rating 3 must never be automated.
     */
    public function testThreeStarReviewIsDisallowed(): void
    {
        $this->assertFalse(
            ReviewModel::isEligibleForAiAutomation(3),
            '3-star review must NEVER be eligible for AI automation.'
        );
    }

    /**
     * Rating 4 is eligible for automated reply.
     */
    public function testFourStarReviewIsAllowed(): void
    {
        $this->assertTrue(
            ReviewModel::isEligibleForAiAutomation(4),
            '4-star review should be eligible for AI reply.'
        );
    }

    /**
     * Rating 5 is eligible for automated reply.
     */
    public function testFiveStarReviewIsAllowed(): void
    {
        $this->assertTrue(
            ReviewModel::isEligibleForAiAutomation(5),
            '5-star review should be eligible for AI reply.'
        );
    }

    /**
     * Out-of-bounds ratings must fail safely.
     */
    public function testOutOfBoundsRatingsAreRejected(): void
    {
        $this->assertFalse(ReviewModel::isEligibleForAiAutomation(0));
        $this->assertFalse(ReviewModel::isEligibleForAiAutomation(6));
        $this->assertFalse(ReviewModel::isEligibleForAiAutomation(-1));
    }
}
