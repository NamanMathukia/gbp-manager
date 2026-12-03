<?php
namespace App\Services;

use App\Models\ReviewModel;
use InvalidArgumentException;
use RuntimeException;

final class ReviewDraft
{
    public function generate(int $rating): string
    {
        if (!ReviewModel::isEligibleForAiAutomation($rating)) {
            throw new InvalidArgumentException('Drafts are restricted to 4- and 5-star reviews.');
        }

        $key = (string) env('openai.apiKey', '');
        $model = (string) env('openai.reviewModel', '');
        if ($key === '' || $model === '') {
            return $rating === 4
                ? 'Thank you for your feedback. We appreciate your visit and look forward to welcoming you again.'
                : 'Thank you for the five stars! We appreciate your support and hope to see you again soon.';
        }

        $response = single_service('curlrequest')->post('https://api.openai.com/v1/responses', [
            'headers' => ['Authorization' => 'Bearer ' . $key],
            'json' => ['model' => $model, 'store' => false, 'max_output_tokens' => 300,
                'instructions' => 'Draft a friendly, concise public business reply. Return only the reply. Do not invent details.',
                'input' => "Draft a reply to a {$rating}-star customer review."],
            'http_errors' => false, 'allow_redirects' => false, 'connect_timeout' => 5, 'timeout' => 20,
        ]);
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('The draft generator is temporarily unavailable.');
        }
        $result = json_decode($response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        foreach ($result['output'] ?? [] as $item) {
            if (($item['type'] ?? '') !== 'message') {
                continue;
            }
            foreach ($item['content'] ?? [] as $part) {
                $text = $part['text'] ?? '';
                if (($part['type'] ?? '') === 'output_text' && is_string($text) && trim($text) !== '') {
                    return mb_strcut(trim($text), 0, 4096);
                }
            }
        }
        throw new RuntimeException('The draft generator returned no reply.');
    }
}
