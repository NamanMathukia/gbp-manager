<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class WorkspaceSession implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $response = service('response')->setHeader('Cache-Control', 'no-store');
        $session = session();
        $user = $session->get('app_user');
        if (!is_array($user) || !is_string($user['sub'] ?? null) || $user['sub'] === '') {
            return $response->setStatusCode(401)->setJSON([
                'success' => false, 'message' => 'Sign in with Google to continue.', 'data' => null,
            ]);
        }

        if (!in_array(strtoupper($request->getMethod()), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $expected = $session->get('app_csrf');
            if (!is_string($expected) || $expected === ''
                || !hash_equals($expected, $request->getHeaderLine('X-CSRF-Token'))) {
                return $response->setStatusCode(403)->setJSON([
                    'success' => false, 'message' => 'Invalid request token.', 'data' => null,
                ]);
            }
        }

        if (in_array('pending', $arguments ?? [], true)) {
            return $response->setStatusCode(503)->setJSON([
                'success' => false, 'message' => 'This operation is pending live Business Profile integration.', 'data' => null,
            ]);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void
    {
        $response->setHeader('Cache-Control', 'no-store');
    }
}
