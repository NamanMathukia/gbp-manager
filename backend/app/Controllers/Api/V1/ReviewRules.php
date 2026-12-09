<?php

// Workspace-scoped review rule editor.
namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Services\ReviewReplyRules;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use RuntimeException;

final class ReviewRules extends BaseController
{
    public function index(): ResponseInterface
    {
        $owner = session()->get('app_user')['sub'];
        $rules = (new ReviewReplyRules())->all($owner);
        return $this->response->setJSON(['success' => true, 'data' => [
            'rules' => $rules, 'revision' => ReviewReplyRules::revision($rules),
            'live_automatic_available' => ReviewReplyRules::permitsLivePublishing($owner),
        ]]);
    }

    public function save(): ResponseInterface
    {
        $owner = session()->get('app_user')['sub'];
        try {
            $input = $this->request->getJSON(true) ?? [];
            $rules = $input['rules'] ?? null;
            $revision = $input['revision'] ?? null;
            if (!is_array($rules) || ($revision !== null && (!is_string($revision) || !preg_match('/^[a-f0-9]{64}$/D', $revision)))) {
                throw new InvalidArgumentException('Provide a valid list of reply rules.');
            }
            return $this->response->setJSON([
                'success' => true, 'message' => 'Reply rules saved.', 'data' => (new ReviewReplyRules())->save($owner, $rules, $revision),
            ]);
        } catch (InvalidArgumentException $error) {
            return $this->response->setStatusCode(422)->setJSON(['success' => false, 'message' => $error->getMessage()]);
        } catch (\UnexpectedValueException $error) {
            return $this->response->setStatusCode(409)->setJSON(['success' => false, 'message' => $error->getMessage()]);
        } catch (RuntimeException) {
            return $this->response->setStatusCode(503)->setJSON(['success' => false, 'message' => 'Reply rules could not be saved. Try again.']);
        }
    }
}
