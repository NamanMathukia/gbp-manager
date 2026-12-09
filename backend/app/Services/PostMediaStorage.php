<?php

// Resolves owned attachment keys and builds download URLs using the current tunnel or configured media origin.

namespace App\Services;

use InvalidArgumentException;

final class PostMediaStorage
{
    public const FORMATS = ['image/jpeg' => 'PHOTO', 'image/png' => 'PHOTO', 'video/mp4' => 'VIDEO'];

    public static function url(string $key): string
    {
        $base = getenv('GBP_POST_MEDIA_BASE_URL') ?: env('posts.publicMediaBaseUrl', '');
        return rtrim((string) $base, '/') . '/' . $key;
    }

    public static function metadata(string $key): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/D', $key)) {
            return null;
        }
        $path = WRITEPATH . 'post-media/' . $key;
        if (!is_file($path) || !is_file($path . '.json')) {
            return null;
        }
        $metadata = json_decode(file_get_contents($path . '.json'), true);
        return isset(self::FORMATS[$metadata['mime'] ?? ''], $metadata['owner']) ? $metadata : null;
    }

    public static function resolve(string $key, string $owner): array
    {
        $metadata = self::metadata($key);
        if (!$metadata || $metadata['owner'] !== $owner) {
            throw new InvalidArgumentException('The saved attachment is unavailable. Attach the file again.');
        }
        $url = self::url($key);
        if (!LocalPostContent::https($url)) {
            throw new InvalidArgumentException('Start the media tunnel with php spark gbp:run before publishing this attachment.');
        }
        return [self::FORMATS[$metadata['mime']], $url];
    }

    public static function savedKey(array $post, string $owner): ?string
    {
        $details = json_decode($post['post_details'] ?? '{}', true);
        if (is_string($details['media_key'] ?? null)) {
            return $details['media_key'];
        }

        // Drafts saved before attachment keys were stored can recover their locally owned file.
        $path = parse_url($post['media_url'] ?? '', PHP_URL_PATH);
        if (!is_string($path) || !preg_match('#^/api/v1/post-media/([a-f0-9]{48})$#D', $path, $match)) {
            return null;
        }
        return (self::metadata($match[1])['owner'] ?? null) === $owner ? $match[1] : null;
    }

    public static function forPublication(array $post, string $owner): array
    {
        if (($post['media_type'] ?? 'NONE') !== 'NONE' && ($key = self::savedKey($post, $owner)) !== null) {
            [$post['media_type'], $post['media_url']] = self::resolve($key, $owner);
        }
        return $post;
    }
}
