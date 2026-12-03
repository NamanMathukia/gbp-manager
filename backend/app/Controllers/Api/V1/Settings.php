<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class Settings extends BaseController
{
    private static array $defaultSettings = [
        'ai_dry_run'                 => true,
        'ai_allowed_ratings'         => [4, 5], // Immutable rule: 4 & 5 stars only
        'ai_template_5_star'         => 'Thank you so much for the glowing 5-star review! We are delighted to hear you had an exceptional experience with our team.',
        'ai_template_4_star'         => "Thank you for sharing your feedback! We're thrilled you had a great experience, and we appreciate your support as we constantly strive for 5-star excellence.",
        'sync_interval_minutes'      => 60,
        'auto_sync_enabled'          => true,
        'token_encryption_cipher'    => 'AES-256-GCM',
        'google_scopes'              => [
            'https://www.googleapis.com/auth/business.manage',
            'openid',
            'email',
            'profile',
        ],
    ];

    /**
     * Get application settings and configuration.
     *
     * GET /api/v1/settings
     */
    public function index(): ResponseInterface
    {
        return $this->response->setJSON([
            'success' => true,
            'message' => 'Settings retrieved successfully.',
            'data'    => self::$defaultSettings,
        ]);
    }

    /**
     * Update application settings.
     * Enforces that 1, 2, or 3 stars can never be added to AI automation.
     *
     * PUT /api/v1/settings
     */
    public function update(): ResponseInterface
    {
        try {
            $rawInput = $this->request->getJSON(true) ?? $this->request->getRawInput();

            if (isset($rawInput['ai_dry_run'])) {
                self::$defaultSettings['ai_dry_run'] = (bool) $rawInput['ai_dry_run'];
            }

            if (isset($rawInput['sync_interval_minutes'])) {
                $interval = (int) $rawInput['sync_interval_minutes'];
                if ($interval >= 15 && $interval <= 1440) {
                    self::$defaultSettings['sync_interval_minutes'] = $interval;
                }
            }

            if (isset($rawInput['auto_sync_enabled'])) {
                self::$defaultSettings['auto_sync_enabled'] = (bool) $rawInput['auto_sync_enabled'];
            }

            if (!empty($rawInput['ai_template_5_star'])) {
                self::$defaultSettings['ai_template_5_star'] = trim((string) $rawInput['ai_template_5_star']);
            }

            if (!empty($rawInput['ai_template_4_star'])) {
                self::$defaultSettings['ai_template_4_star'] = trim((string) $rawInput['ai_template_4_star']);
            }

            // GUARDRULE: Check if client attempted to enable 1, 2, or 3 star ratings
            if (isset($rawInput['ai_allowed_ratings'])) {
                $requested = (array) $rawInput['ai_allowed_ratings'];
                foreach ($requested as $star) {
                    if (in_array((int) $star, [1, 2, 3], true)) {
                        return $this->response->setStatusCode(422)->setJSON([
                            'success' => false,
                            'message' => 'Security Violation: Automated replies for 1, 2, or 3 star reviews are strictly prohibited by architecture policy and cannot be enabled in settings.',
                            'data'    => null,
                        ]);
                    }
                }
            }

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Settings updated successfully.',
                'data'    => self::$defaultSettings,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Settings update failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Failed to update settings.',
                'data'    => null,
            ]);
        }
    }
}
