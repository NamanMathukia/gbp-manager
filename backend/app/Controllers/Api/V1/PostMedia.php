<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Services\LocalPostContent;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

final class PostMedia extends BaseController
{
    private const FORMATS = ['image/jpeg' => 'PHOTO', 'image/png' => 'PHOTO', 'video/mp4' => 'VIDEO'];

    public function upload(): ResponseInterface
    {
        $file = $this->request->getFile('file');
        $mime = $file && $file->isValid() ? $file->getMimeType() : '';
        $type = self::FORMATS[$mime] ?? null;
        if (!$type || $file->getSize() < 1 || $file->getSize() > ($type === 'PHOTO' ? 5 : 30) * 1024 * 1024) {
            return $this->response->setStatusCode(422)->setJSON([
                'message' => 'Choose a JPEG or PNG up to 5 MB, or an MP4 up to 30 MB.',
            ]);
        }

        if ($type === 'PHOTO') {
            $dimensions = @getimagesize($file->getTempName());
            if ($file->getSize() < 10_240 || !$dimensions || $dimensions[0] < 250 || $dimensions[1] < 250) {
                return $this->response->setStatusCode(422)->setJSON([
                    'message' => 'Choose a JPEG or PNG at least 10 KB and 250 by 250 pixels.',
                ]);
            }
        }

        $key = bin2hex(random_bytes(24));
        if (!LocalPostContent::https(self::url($key))) {
            return $this->response->setStatusCode(503)->setJSON([
                'message' => 'Post uploads require a publicly reachable HTTPS post media endpoint.',
            ]);
        }
        $directory = WRITEPATH . 'post-media';
        $file->move($directory, $key);
        $metadata = ['mime' => $mime, 'owner' => session()->get('app_user')['sub']];
        if (file_put_contents($directory . '/' . $key . '.json', json_encode($metadata, JSON_THROW_ON_ERROR)) === false) {
            unlink($directory . '/' . $key);
            return $this->response->setStatusCode(500)->setJSON(['message' => 'Could not store the attachment.']);
        }
        return $this->response->setStatusCode(201)->setJSON(['success' => true, 'data' => ['key' => $key]]);
    }

    public function show(string $key): ResponseInterface
    {
        $metadata = self::metadata($key);
        if (!$metadata) {
            return $this->response->setStatusCode(404);
        }
        return $this->response->setContentType($metadata['mime'], '')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody(file_get_contents(WRITEPATH . 'post-media/' . $key));
    }

    public static function resolve(string $key, string $owner): array
    {
        $metadata = self::metadata($key);
        $url = self::url($key);
        if (!$metadata || $metadata['owner'] !== $owner || !LocalPostContent::https($url)) {
            throw new InvalidArgumentException('Upload the attachment again and check the HTTPS media endpoint.');
        }
        return [self::FORMATS[$metadata['mime']], $url];
    }

    private static function url(string $key): string
    {
        return rtrim((string) env('posts.publicMediaBaseUrl', ''), '/') . '/' . $key;
    }

    private static function metadata(string $key): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/D', $key)) {
            return null;
        }
        $path = WRITEPATH . 'post-media/' . $key;
        return is_file($path) && is_file($path . '.json')
            ? json_decode(file_get_contents($path . '.json'), true) : null;
    }
}
