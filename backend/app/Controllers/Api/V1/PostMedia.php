<?php

// Accepts authenticated uploads and serves attachments by opaque key for Google to download.

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Services\LocalPostContent;
use App\Services\PostMediaStorage;
use CodeIgniter\HTTP\ResponseInterface;

final class PostMedia extends BaseController
{
    public function upload(): ResponseInterface
    {
        $file = $this->request->getFile('file');
        $mime = $file && $file->isValid() ? $file->getMimeType() : '';
        $type = PostMediaStorage::FORMATS[$mime] ?? null;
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

        // The opaque key doubles as Google's download capability. Workspace ownership stays in local metadata.
        $key = bin2hex(random_bytes(24));
        if (!LocalPostContent::https(PostMediaStorage::url($key))) {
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
        $metadata = PostMediaStorage::metadata($key);
        if (!$metadata) {
            return $this->response->setStatusCode(404);
        }
        return $this->response->setContentType($metadata['mime'], '')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody(file_get_contents(WRITEPATH . 'post-media/' . $key));
    }

}
