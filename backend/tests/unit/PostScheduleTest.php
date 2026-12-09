<?php

// Covers UTC conversion, calendar rollover, and ambiguous daylight-saving times.

namespace Tests\Unit;

use App\Services\PostSchedule;
use CodeIgniter\Test\CIUnitTestCase;

final class PostScheduleTest extends CIUnitTestCase
{
    public function testConvertsUserTimeToUtcAcrossMidnight(): void
    {
        $day = gmdate('Y-m-d', time() + 7 * 86400);
        $priorDay = gmdate('Y-m-d', strtotime($day . 'T00:00:00Z') - 86400);
        self::assertSame([$priorDay . ' 19:00:00', 'Asia/Kolkata'], PostSchedule::parse([
            'scheduled_local_time' => $day . 'T00:30', 'schedule_timezone' => 'Asia/Kolkata',
        ]));
    }

    public function testRejectsSkippedAndRepeatedDaylightSavingTimes(): void
    {
        $year = (int) gmdate('Y') + 1;
        $spring = new \DateTimeImmutable("second sunday of March {$year}", new \DateTimeZone('UTC'));
        $autumn = new \DateTimeImmutable("first sunday of November {$year}", new \DateTimeZone('UTC'));
        foreach ([$spring->format('Y-m-d') . 'T02:30', $autumn->format('Y-m-d') . 'T01:30'] as $local) {
            try {
                PostSchedule::parse(['scheduled_local_time' => $local, 'schedule_timezone' => 'America/New_York']);
                self::fail('Accepted an ambiguous or nonexistent local time.');
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('skipped or repeated', $error->getMessage());
            }
        }
    }
}
