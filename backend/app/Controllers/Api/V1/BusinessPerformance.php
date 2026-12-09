<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Services\BusinessProfileImportFailure;
use App\Services\LiveBusinessProfile;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

// Reads live daily metrics for a location in the current workspace.
final class BusinessPerformance extends BaseController
{
    public function index(int $id): ResponseInterface
    {
        $owner = session()->get('app_user')['sub'];
        $business = LiveBusinessProfile::ownedBusiness($id, $owner);
        if (!$business) return $this->result(404, 'Business profile not found.');

        $start = $this->date($this->request->getGet('start'));
        $end = $this->date($this->request->getGet('end'));
        if (!$start || !$end || $start > $end || $start->diff($end)->days > 185) {
            return $this->result(422, 'Choose a valid date range of up to 186 days.');
        }

        $view = $this->request->getGet('view') ?? 'daily';
        $page = $this->request->getGet('page_token') ?? '';
        if (!in_array($view, ['daily', 'keywords'], true) || !is_string($page) || strlen($page) > 2048) {
            return $this->result(422, 'Choose a valid performance view and page.');
        }

        try {
            $profile = LiveBusinessProfile::forBusiness($business, $owner);
            $data = $view === 'keywords'
                ? $profile->performanceKeywords($business, $start, $end, $page)
                : $profile->performance($business, $start, $end);
            return $this->result(200, 'Performance retrieved.', $data);
        } catch (BusinessProfileImportFailure $error) {
            $message = in_array($error->getCode(), [401, 403, 429], true)
                ? $error->getMessage()
                : 'Google could not load performance data for this request. Check the selected dates and try again.';
            return $this->result(502, $message);
        } catch (Throwable $error) {
            log_message('error', 'Performance request failed for location {id} ({type}).', ['id' => $id, 'type' => $error::class]);
            return $this->result(502, 'Google performance data could not be loaded. Try again later.');
        }
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    private function result(int $status, string $message, ?array $data = null): ResponseInterface
    {
        return $this->response->setHeader('Cache-Control', 'no-store')->setStatusCode($status)
            ->setJSON(['success' => $status < 400, 'message' => $message, 'data' => $data]);
    }
}
