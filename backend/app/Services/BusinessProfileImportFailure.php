<?php

// Translates Google HTTP errors into user-facing messages without returning raw credentials or payloads.

namespace App\Services;

use RuntimeException;

final class BusinessProfileImportFailure extends RuntimeException
{
    public static function fromGoogle(int $status, string $body, string $api, bool $localPost = false): self
    {
        $error = json_decode($body, true);
        $reasons = [];
        $zeroQuota = false;
        $invalidMedia = false;

        foreach (($error['error']['details'] ?? []) as $detail) {
            if ($localPost && ($detail['@type'] ?? '') === 'type.googleapis.com/google.rpc.BadRequest') {
                foreach (($detail['fieldViolations'] ?? []) as $violation) {
                    $invalidMedia = $invalidMedia || preg_match('/^media(?:\b|\[)/', $violation['field'] ?? '') === 1;
                }
            }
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
            $localPost && $status === 400 && $invalidMedia => 'Google rejected the post attachment (HTTP 400). Check that the public URL downloads the original file and that the file meets Google’s media requirements.',
            $localPost && $status === 400 => 'Google rejected the post request (HTTP 400). Check post content and any attached media.',
            $localPost && $status === 404 => 'Google could not find the selected location or post (HTTP 404). Refresh the Posts page.',
            $localPost && $status === 429 => 'Google limited post requests (HTTP 429). Wait and retry.',
            $localPost => "Google could not complete the post request (HTTP {$status}).",
            default => 'Google Business Profile is unavailable. Try importing again later.',
        };

        return new self($message, $status);
    }
}
