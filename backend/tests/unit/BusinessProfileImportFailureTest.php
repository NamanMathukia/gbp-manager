<?php

// Exercises Google error translation using fixture responses and quota details.

namespace Tests\Unit;

use App\Services\BusinessProfileImportFailure;
use PHPUnit\Framework\TestCase;

final class BusinessProfileImportFailureTest extends TestCase
{
    public function testZeroQuotaIsActionableAndDoesNotExposeTheProviderMessage(): void
    {
        $body = '{"error":{"message":"provider diagnostic","details":[{"@type":"type.googleapis.com/google.rpc.ErrorInfo","reason":"RATE_LIMIT_EXCEEDED","metadata":{"quota_limit_value":"0"}}]}}';
        $message = BusinessProfileImportFailure::fromGoogle(429, $body, 'My Business Business Information API')->getMessage();
        self::assertStringContainsString('zero request quota', $message);
        self::assertStringContainsString('My Business Business Information API', $message);
        self::assertStringNotContainsString('provider diagnostic', $message);
    }

    public function testDisabledApiIdentifiesWhichServiceToEnable(): void
    {
        $body = '{"error":{"details":[{"@type":"type.googleapis.com/google.rpc.ErrorInfo","reason":"SERVICE_DISABLED"}]}}';
        $message = BusinessProfileImportFailure::fromGoogle(403, $body, 'My Business Account Management API')->getMessage();
        self::assertStringContainsString('Enable the My Business Account Management API', $message);
    }

    public function testRateLimitWithoutQuotaDetailsDoesNotClaimApprovalIsMissing(): void
    {
        $message = BusinessProfileImportFailure::fromGoogle(429, 'unavailable', 'Business Information API')->getMessage();
        self::assertStringContainsString('If the limit is zero', $message);
        self::assertStringNotContainsString('has a zero request quota', $message);
    }
}
