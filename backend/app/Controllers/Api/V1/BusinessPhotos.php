<?php

// Reads and uploads photos for a location owned by the signed-in workspace.
namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\ChangeHistoryModel;
use App\Services\BusinessProfileImportFailure;
use App\Services\LiveBusinessProfile;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class BusinessPhotos extends BaseController
{
    private const CATEGORIES = ['ADDITIONAL', 'EXTERIOR', 'INTERIOR', 'PRODUCT', 'AT_WORK', 'TEAMS',
        'FOOD_AND_DRINK', 'MENU', 'COMMON_AREA', 'ROOMS'];

    public function index(int $id): ResponseInterface
    {
        $owner = session()->get('app_user')['sub'];
        $business = LiveBusinessProfile::ownedBusiness($id, $owner);
        if (!$business) return $this->result(404, 'Business profile not found.');
        $source = $this->request->getGet('source') ?? 'business';
        $token = $this->request->getGet('page_token') ?? '';
        if (!in_array($source, ['business', 'customers'], true) || !is_string($token) || strlen($token) > 2048) {
            return $this->result(422, 'Choose a valid photo source and page.');
        }
        try {
            $page = LiveBusinessProfile::forBusiness($business, $owner)->profilePhotos($business, $source === 'customers', $token);
            return $this->result(200, 'Photos retrieved.', $page);
        } catch (Throwable $error) {
            return $this->result(502, $this->message($error, false));
        }
    }

    public function upload(int $id): ResponseInterface
    {
        $owner = session()->get('app_user')['sub'];
        $business = LiveBusinessProfile::ownedBusiness($id, $owner);
        if (!$business) return $this->result(404, 'Business profile not found.');
        $category = $this->request->getPost('category') ?? 'ADDITIONAL';
        if (!in_array($category, self::CATEGORIES, true)) return $this->result(422, 'Choose a supported photo category.');

        $file = $this->request->getFile('file');
        if (!$file || !$file->isValid() || $file->getSize() < 10_240 || $file->getSize() > 5 * 1024 * 1024) {
            return $this->result(422, 'Select a JPEG or PNG photo between 10 KB and 5 MB.');
        }
        $mime = $file->getMimeType();
        $dimensions = @getimagesize($file->getTempName());
        if (!in_array($mime, ['image/jpeg', 'image/png'], true) || !$dimensions || $dimensions['mime'] !== $mime
            || $dimensions[0] < 250 || $dimensions[1] < 250) {
            return $this->result(422, 'Select a JPEG or PNG photo at least 250 × 250 pixels.');
        }
        $bytes = file_get_contents($file->getTempName());
        if ($bytes === false) return $this->result(500, 'Could not read the selected photo.');

        try {
            $photo = LiveBusinessProfile::forBusiness($business, $owner)->uploadProfilePhoto($business, $bytes, $mime, $category);
        } catch (Throwable $error) {
            $message = $this->message($error, true);
            $this->audit($business, $category, null, $message);
            return $this->result($error instanceof BusinessProfileImportFailure && $error->getCode() === 400 ? 422 : 502, $message);
        }

        // A local audit failure must not prompt an accidental repeat of an accepted remote upload.
        $saved = $this->audit($business, $category, $photo['id'], null);
        return $this->result(201, $saved
            ? 'Photo submitted to Google. It may take time to appear publicly.'
            : 'Google received the photo, but the app could not save its activity record.', $photo);
    }

    private function audit(array $business, string $category, ?string $id, ?string $error): bool
    {
        try {
            return model(ChangeHistoryModel::class)->record([
                'business_id' => $business['id'], 'google_account_id' => $business['google_account_id'],
                'action_type' => 'photo_uploaded', 'entity_type' => 'photo', 'entity_id' => $id === null ? null : substr($id, -128),
                'field_name' => 'category', 'new_value' => $category, 'status' => $error ? 'failed' : 'success', 'error_details' => $error,
            ]);
        } catch (Throwable) {
            log_message('error', 'Could not record photo upload activity for business {id}.', ['id' => $business['id']]);
            return false;
        }
    }

    private function message(Throwable $error, bool $upload): string
    {
        if ($error instanceof BusinessProfileImportFailure) {
            if (in_array($error->getCode(), [401, 403], true)) return $error->getMessage();
            if ($error->getCode() === 429) return 'Google is limiting photo requests. Wait a moment and try again.';
            if ($upload && $error->getCode() === 400) return 'Google rejected the photo or category. Check the file and try again.';
        }
        return $upload ? 'Google could not confirm the upload. Refresh the gallery before trying again.'
            : 'Google photos could not be loaded. Refresh the gallery to try again.';
    }

    private function result(int $status, string $message, ?array $data = null): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['success' => $status < 400, 'message' => $message, 'data' => $data]);
    }
}
