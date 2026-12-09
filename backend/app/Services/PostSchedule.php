<?php

// Converts user-selected publish times into UTC and rejects ambiguous daylight-saving times.

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class PostSchedule
{
    public static function parse(array $input): array
    {
        $local = $input['scheduled_local_time'] ?? null;
        $timestamp = $input['scheduled_at'] ?? null;
        if ($local === null && $timestamp === null) {
            return [null, null];
        }

        $zoneName = $input['schedule_timezone'] ?? null;
        if ($zoneName !== null && (!is_string($zoneName)
            || !in_array($zoneName, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true))) {
            throw new InvalidArgumentException('Choose a valid publish time zone.');
        }
        if ($local !== null) {
            if ($zoneName === null || $timestamp !== null || !is_string($local)) {
                throw new InvalidArgumentException('Provide one publish time and its time zone.');
            }
            $instant = self::fromLocalTime($local, new DateTimeZone($zoneName));
        } else {
            if (!is_string($timestamp) || !preg_match(
                '/^\d{4}-\d\d-\d\dT(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,9})?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/D',
                $timestamp,
            )) {
                throw new InvalidArgumentException('Use an ISO 8601 publish time with a timezone.');
            }
            $timestamp = preg_replace('/(\.\d{6})\d+(?=Z|[+-])/', '$1', $timestamp);
            $instant = DateTimeImmutable::createFromFormat(
                str_contains($timestamp, '.') ? '!Y-m-d\TH:i:s.uP' : '!Y-m-d\TH:i:sP',
                $timestamp,
            );
            if (!$instant || DateTimeImmutable::getLastErrors() !== false) {
                throw new InvalidArgumentException('Choose a valid publish date and time.');
            }
        }

        if ($instant->getTimestamp() <= time()) {
            throw new InvalidArgumentException('Choose a future publish time.');
        }
        return [$instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $zoneName];
    }

    private static function fromLocalTime(string $value, DateTimeZone $zone): DateTimeImmutable
    {
        $format = 'Y-m-d\TH:i';
        $wall = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('UTC'));
        if (!$wall || DateTimeImmutable::getLastErrors() !== false || $wall->format($format) !== $value) {
            throw new InvalidArgumentException('Choose a valid publish date and time.');
        }

        $wallSecond = $wall->getTimestamp();
        // Round-trip through nearby offsets. Gaps have no match and repeated wall times have two.
        $transitions = $zone->getTransitions($wallSecond - 86400, $wallSecond + 86400);
        $offsets = array_unique(array_column($transitions ?: [], 'offset'));
        $matches = [];
        foreach ($offsets as $offset) {
            $candidate = $wall->setTimestamp($wallSecond - $offset)->setTimezone($zone);
            if ($candidate->format($format) === $value) {
                $matches[] = $candidate;
            }
        }
        if (count($matches) !== 1) {
            throw new InvalidArgumentException('That local time is skipped or repeated because of a time zone change. Choose another time.');
        }
        return $matches[0];
    }
}
