<?php

// Validates post-specific content and converts the editor values to the Google Local Posts payload.

namespace App\Services;

use InvalidArgumentException;

final class LocalPostContent
{
    public static function details(array $input, ?string $existingType = null): array
    {
        $type = $input['topic_type'] ?? 'STANDARD';
        if (!in_array($type, ['STANDARD', 'EVENT', 'OFFER'], true) && $type !== $existingType) {
            throw new InvalidArgumentException('Choose Update, Event, or Offer.');
        }

        $details = ['topic_type' => $type];
        if (!in_array($type, ['EVENT', 'OFFER'], true)) {
            return $details;
        }

        $title = trim((string) ($input['event_title'] ?? ''));
        $start = (string) ($input['event_start'] ?? '');
        $end = (string) ($input['event_end'] ?? '');
        if ($title === '' || mb_strlen($title) > 100 || $end < $start) {
            throw new InvalidArgumentException('Enter an event title and a valid start and end.');
        }
        $details['event'] = ['title' => $title, 'schedule' => array_merge(
            self::dateParts($start, 'start'), self::dateParts($end, 'end'),
        )];

        if ($type === 'OFFER') {
            $details['offer'] = array_filter([
                'couponCode' => trim((string) ($input['coupon_code'] ?? '')),
                'redeemOnlineUrl' => trim((string) ($input['redeem_url'] ?? '')),
                'termsConditions' => trim((string) ($input['terms'] ?? '')),
            ], static fn ($value) => $value !== '');
            if (isset($details['offer']['redeemOnlineUrl']) && !self::https($details['offer']['redeemOnlineUrl'])) {
                throw new InvalidArgumentException('Use an HTTPS link for offer redemption.');
            }
        }
        return $details;
    }

    private static function dateParts(string $value, string $edge): array
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T([01]\d|2[0-3]):([0-5]\d))?$/D', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidArgumentException('Enter valid event dates and times for the business location.');
        }
        $data = [$edge . 'Date' => ['year' => (int) $parts[1], 'month' => (int) $parts[2], 'day' => (int) $parts[3]]];
        // Google's TimeInterval requires both times, including for an all-day selection.
        $end = $edge === 'end';
        $data[$edge . 'Time'] = [
            'hours' => isset($parts[4]) ? (int) $parts[4] : ($end ? 23 : 0),
            'minutes' => isset($parts[5]) ? (int) $parts[5] : ($end ? 59 : 0),
        ];
        if ($end && !isset($parts[4])) {
            $data[$edge . 'Time']['seconds'] = 59;
        }
        return $data;
    }

    public static function googleBody(array $post, array $details): array
    {
        $type = $details['topic_type'] ?? 'STANDARD';
        $body = ['languageCode' => 'en', 'summary' => $post['summary'], 'topicType' => $type];
        if (in_array($post['media_type'], ['PHOTO', 'VIDEO'], true)) {
            $body['media'] = [['mediaFormat' => $post['media_type'], 'sourceUrl' => $post['media_url']]];
        }
        if ($type !== 'OFFER' && !in_array($post['call_to_action_type'], [null, 'NONE'], true)) {
            $body['callToAction'] = ['actionType' => $post['call_to_action_type']];
            if ($post['call_to_action_type'] !== 'CALL') {
                $body['callToAction']['url'] = $post['call_to_action_url'];
            }
        }
        if (isset($details['event'])) {
            $event = $details['event'];
            $event['schedule'] += [
                'startTime' => ['hours' => 0, 'minutes' => 0],
                'endTime' => ['hours' => 23, 'minutes' => 59, 'seconds' => 59],
            ];
            $body['event'] = $event;
        }
        if (!empty($details['offer'])) {
            $body['offer'] = $details['offer'];
        }
        return $body;
    }

    public static function https(mixed $url): bool
    {
        return is_string($url) && strlen($url) <= 512 && filter_var($url, FILTER_VALIDATE_URL)
            && parse_url($url, PHP_URL_SCHEME) === 'https' && parse_url($url, PHP_URL_USER) === null;
    }
}
