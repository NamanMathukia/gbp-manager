<?php

// Validates one decision per review and keeps ambiguous photo information from matching photo-specific rules.
namespace App\Services;

use App\Models\ReviewModel;
use InvalidArgumentException;
use RuntimeException;

final class ReviewReplyRules
{
    public function all(string $owner): array
    {
        $row = db_connect()->table('review_rule_sets')->where('owner_sub', $owner)->get()->getRowArray();
        return $row ? json_decode($row['rules'], true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public function save(string $owner, array $input, ?string $revision = null): array
    {
        if (!array_is_list($input) || count($input) > 30) throw new InvalidArgumentException('Use at most 30 reply rules.');
        $db = db_connect();
        $lock = 'review_rules_' . substr(hash('sha256', $owner), 0, 40);
        if ((int) $db->query('SELECT GET_LOCK(?, 5) AS acquired', [$lock])->getRowArray()['acquired'] !== 1) {
            throw new RuntimeException('Reply rules are being saved. Try again.');
        }
        try {
            $rules = [];
            $current = $this->all($owner);
            if ($revision !== null && !hash_equals(self::revision($current), $revision)) {
                throw new \UnexpectedValueException('Reply rules changed since this page was opened. Reload before saving.');
            }
            $previous = array_column($current, null, 'id');
            foreach ($input as $row) {
                if (!is_array($row)) throw new InvalidArgumentException('Provide a valid rule.');
                $rule = self::validate($row);
                if (isset($rules[$rule['id']])) throw new InvalidArgumentException('Each reply rule must have a unique ID.');
                foreach ($rules as $other) {
                    if (self::overlap($other, $rule)) {
                        throw new InvalidArgumentException('“' . $rule['name'] . '” overlaps with “' . $other['name'] . '”. Change their ratings, text, or photo conditions.');
                    }
                }
                if ($rule['action'] === 'automatic') {
                    if (!self::permitsLivePublishing($owner)) {
                        throw new InvalidArgumentException('Automatic replies are available only to the authorized project owner.');
                    }
                    $old = $previous[$rule['id']] ?? null;
                    if (!empty($old['automatic_from']) && array_intersect_key($old, $rule) === $rule) {
                        $rule['automatic_from'] = $old['automatic_from'];
                    } elseif (($row['automatic_consent'] ?? false) === true) {
                        $rule['automatic_from'] = gmdate('Y-m-d H:i:s');
                    } else {
                        throw new InvalidArgumentException('Confirm automatic publication for “' . $rule['name'] . '”.');
                    }
                }
                $rules[$rule['id']] = $rule + ['automatic_from' => null];
            }
            $rules = array_values($rules);
            // An unchanged save can affect zero rows and still succeed.
            if ($db->table('review_rule_sets')->upsert(['owner_sub' => $owner, 'rules' => json_encode($rules, JSON_THROW_ON_ERROR)]) === false) {
                throw new RuntimeException('Could not save reply rules.');
            }
            return $rules;
        } finally {
            $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    public static function revision(array $rules): string
    {
        return hash('sha256', json_encode($rules, JSON_THROW_ON_ERROR));
    }

    private static function validate(array $input): array
    {
        $id = $input['id'] ?? '';
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $ratings = $input['ratings'] ?? [];
        $text = $input['text'] ?? null;
        $photo = $input['photo'] ?? null;
        $action = $input['action'] ?? null;
        $template = $input['template'] ?? null;
        if (!is_string($id) || !preg_match('/^[a-zA-Z0-9-]{1,64}$/D', $id)
            || $name === '' || mb_strlen($name) > 80 || !is_array($ratings) || !array_is_list($ratings) || !$ratings
            || array_filter($ratings, static fn ($rating) => !in_array($rating, [1, 2, 3, 4, 5], true))
            || !in_array($text, ['any', 'with', 'without'], true)
            || !in_array($photo, ['any', 'with', 'without'], true)
            || !in_array($action, ['manual', 'template', 'automatic'], true)
            || ($action !== 'manual' && (!is_string($template) || trim($template) === '' || strlen($template) > 4096))) {
            throw new InvalidArgumentException('Choose a rule name, ratings, conditions, and a valid reply method and template.');
        }
        $ratings = array_values(array_unique($ratings));
        sort($ratings);
        if ($action === 'automatic' && array_filter($ratings, static fn ($rating) => !ReviewModel::canAutomaticallyReply($rating))) {
            throw new InvalidArgumentException('Reviews rated 1–3 stars require manual sending. Choose Review before sending for this rule.');
        }
        return ['id' => $id, 'name' => $name, 'ratings' => $ratings, 'text' => $text, 'photo' => $photo,
            'action' => $action, 'template' => $action === 'manual' ? null : $template];
    }

    private static function overlap(array $left, array $right): bool
    {
        return array_intersect($left['ratings'], $right['ratings'])
            && ($left['text'] === 'any' || $right['text'] === 'any' || $left['text'] === $right['text'])
            && ($left['photo'] === 'any' || $right['photo'] === 'any' || $left['photo'] === $right['photo']);
    }

    public static function match(array $rules, array $review): ?array
    {
        $text = trim((string) ($review['comment'] ?? '')) === '' ? 'without' : 'with';
        $photo = ($review['photo_present'] ?? null) === null ? 'unknown'
            : ((int) $review['photo_present'] === 1 ? 'with' : 'without');
        $matches = array_filter($rules, static fn ($rule) =>
            in_array((int) $review['star_rating'], $rule['ratings'], true)
            && in_array($rule['text'], ['any', $text], true)
            && ($rule['photo'] === 'any' || $rule['photo'] === $photo));
        // Fail closed if conflicting rules ever appear in stored data.
        return count($matches) === 1 ? reset($matches) : null;
    }

    public static function permitsLivePublishing(string $owner): bool
    {
        $firstParty = (string) env('reviews.automaticOwnerSub', '');
        return $firstParty !== '' && hash_equals($firstParty, $owner);
    }
}
