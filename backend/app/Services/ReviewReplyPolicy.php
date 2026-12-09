<?php

// Stores reply methods by rating and checks downgrade, opt-in, and first-party authorization rules.
namespace App\Services;

use App\Models\ReviewModel;
use InvalidArgumentException;

final class ReviewReplyPolicy
{
    public const RATINGS = [4, 5];

    public function forRating(string $owner, int $rating): array
    {
        $default = ['rating' => $rating, 'mode' => 'manual', 'delivery' => 'review', 'template' => null, 'automatic_from' => null];
        if (!ReviewModel::isEligibleForAiAutomation($rating)) {
            return $default;
        }
        $stored = db_connect()->table('review_reply_policies')->where('owner_sub', $owner)->where('rating', $rating)->get()->getRowArray();
        if (!$stored) {
            return $default;
        }
        unset($stored['owner_sub']);
        $stored['rating'] = $rating;
        return $stored;
    }

    public function update(string $owner, int $rating, array $input): array
    {
        if (!ReviewModel::isEligibleForAiAutomation($rating)) {
            throw new InvalidArgumentException('1- to 3-star reviews are always manual.');
        }
        $mode = $input['mode'] ?? null;
        $delivery = $input['delivery'] ?? null;
        $text = $input['template'] ?? null;
        if (!in_array($mode, ['manual', 'template', 'ai'], true)
            || !in_array($delivery, ['review', 'automatic'], true)
            || ($mode === 'manual' && $delivery !== 'review')
            || ($mode === 'template' && (!is_string($text) || trim($text) === '' || strlen($text) > 4096))) {
            throw new InvalidArgumentException('Choose one valid reply method and supply its template when needed.');
        }
        $previous = $this->forRating($owner, $rating);
        $template = $mode === 'template' ? $text : null;
        $changed = $previous['mode'] !== $mode || $previous['delivery'] !== $delivery || $previous['template'] !== $template;
        $automaticFrom = null;
        if ($delivery === 'automatic') {
            if ($changed && ($input['automatic_consent'] ?? null) !== true) {
                throw new InvalidArgumentException('Confirm automatic Google publication for this rating and reply method.');
            }
            $automaticFrom = $changed ? gmdate('Y-m-d H:i:s') : $previous['automatic_from'];
        }
        db_connect()->table('review_reply_policies')->upsert([
            'owner_sub' => $owner, 'rating' => $rating, 'mode' => $mode, 'delivery' => $delivery,
            'template' => $template, 'automatic_from' => $automaticFrom,
        ]);
        return $this->forRating($owner, $rating);
    }

    public static function permitsLivePublishing(string $owner): bool
    {
        $firstParty = (string) env('reviews.automaticOwnerSub', '');
        return $firstParty !== '' && hash_equals($firstParty, $owner);
    }
}
