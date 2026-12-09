<?php

// Exposes per-rating reply settings and applies the server-side consent rules on save.
namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Services\ReviewReplyPolicy;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

final class ReviewPolicies extends BaseController
{
    public function index(): ResponseInterface
    {
        $owner = session()->get('app_user')['sub'];
        $policy = new ReviewReplyPolicy();
        return $this->response->setJSON(['success' => true, 'data' => [
            'live_automatic_available' => ReviewReplyPolicy::permitsLivePublishing($owner),
            'policies' => array_map(static fn (int $rating) => $policy->forRating($owner, $rating), ReviewReplyPolicy::RATINGS),
        ]]);
    }

    public function update(int $rating): ResponseInterface
    {
        try {
            $input = $this->request->getJSON(true);
            if (!is_array($input)) {
                throw new InvalidArgumentException('Provide a reply policy object.');
            }
            $row = (new ReviewReplyPolicy())->update(session()->get('app_user')['sub'], $rating, $input);
            return $this->response->setJSON(['success' => true, 'data' => $row]);
        } catch (InvalidArgumentException $error) {
            return $this->response->setStatusCode(422)->setJSON(['success' => false, 'message' => $error->getMessage()]);
        }
    }
}
