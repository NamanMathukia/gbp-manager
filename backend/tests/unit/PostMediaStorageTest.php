<?php

// Checks that saved attachments use the current media origin and cannot be resolved by another owner.

namespace Tests\Unit;

use App\Services\PostMediaStorage;
use CodeIgniter\Test\CIUnitTestCase;

final class PostMediaStorageTest extends CIUnitTestCase
{
    public function testSavedLocalAttachmentUsesTheActiveTunnelForBothDraftFormats(): void
    {
        $directory = WRITEPATH . 'post-media';
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $key = bin2hex(random_bytes(24));
        $file = $directory . '/' . $key;
        $previousBase = getenv('GBP_POST_MEDIA_BASE_URL');
        try {
            file_put_contents($file, 'fixture');
            file_put_contents($file . '.json', json_encode(['owner' => 'local-owner', 'mime' => 'image/png']));
            putenv('GBP_POST_MEDIA_BASE_URL=https://active.example.test/api/v1/post-media');
            $legacy = ['media_type' => 'PHOTO', 'media_url' => 'https://previous.example.test/api/v1/post-media/' . $key];
            $current = $legacy + ['post_details' => json_encode(['media_key' => $key])];
            foreach ([$legacy, $current] as $post) {
                self::assertSame('https://active.example.test/api/v1/post-media/' . $key,
                    PostMediaStorage::forPublication($post, 'local-owner')['media_url']);
            }
            self::assertNull(PostMediaStorage::savedKey($legacy, 'different-owner'));
            $this->expectException(\InvalidArgumentException::class);
            PostMediaStorage::forPublication($current, 'different-owner');
        } finally {
            putenv($previousBase === false ? 'GBP_POST_MEDIA_BASE_URL' : 'GBP_POST_MEDIA_BASE_URL=' . $previousBase);
            unlink($file . '.json');
            unlink($file);
        }
    }
}
