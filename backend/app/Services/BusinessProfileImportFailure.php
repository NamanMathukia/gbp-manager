<?php

namespace App\Services;

use RuntimeException;

final class BusinessProfileImportFailure extends RuntimeException
{
    public static function fromGoogle(int $status, string $body, string $api): self
    {
        $error = json_decode($body, true);
        $reasons = [];
        $zeroQuota = false;

        foreach (($error['error']['details'] ?? []) as $detail) {
            if (($detail['@type'] ?? '') === 'type.googleapis.com/google.rpc.ErrorInfo') {
                $reasons[] = $detail['reason'] ?? '';
                $limit = $detail['metadata']['quota_limit_value'] ?? null;
                $zeroQuota = $zeroQuota || $limit === '0' || $limit === 0;
            }
        }

        $message = match (true) {
            $status === 401 => 'Google authorization expired. Reconnect this Google account and try again.',
            in_array('SERVICE_DISABLED', $reasons, true) => "Enable the {$api} in the Google Cloud project used by this app, then retry.",
            in_array('ACCESS_TOKEN_SCOPE_INSUFFICIENT', $reasons, true) => 'Reconnect this Google account and grant Business Profile management permission.',
            $zeroQuota => "The {$api} has a zero request quota. Retry the import after Google grants your project Business Profile API access.",
            $status === 429 => "Google blocked the import because of the {$api} quota. Check Requests per minute in Google Cloud. If the limit is zero, wait for API access approval. Otherwise, wait a minute before retrying.",
            $status === 403 => "Google refused access to the {$api}. Check that the project is approved for Business Profile API access and that this Google account manages the profile.",
            default => 'Google Business Profile is unavailable. Try importing again later.',
        };

        return new self($message, $status);
    }
}
