<?php
namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\ChangeHistoryModel;
use App\Services\BusinessProfileDiscovery;
use App\Services\BusinessProfileImportFailure;
use App\Services\LiveBusinessProfile;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use Throwable;

final class ProfileEditor extends BaseController
{
    public function show(int $id): ResponseInterface
    {
        return $this->withLocation($id, static fn (LiveBusinessProfile $google, array $business) => [
            'location' => $google->editableProfile($business), 'mapPinEditable' => LiveBusinessProfile::allowsMapPin(),
        ]);
    }

    public function categories(int $id): ResponseInterface
    {
        $term = $this->request->getGet('q');
        $region = $this->request->getGet('region');
        if (!is_string($term) || mb_strlen(trim($term)) < 2 || mb_strlen($term) > 80 || !is_string($region)) {
            return $this->response->setStatusCode(422)->setJSON(['success' => false, 'message' => 'Enter a category search and country code.']);
        }
        return $this->withLocation($id, static fn (LiveBusinessProfile $google) => $google->findCategories(trim($term), strtoupper($region)));
    }

    public function attributes(int $id): ResponseInterface
    {
        return $this->withLocation($id, static fn (LiveBusinessProfile $google, array $business) => $google->profileAttributes($business));
    }

    public function save(int $id): ResponseInterface
    {
        return $this->withLocation($id, fn (LiveBusinessProfile $google, array $business) => $this->write($google, $business, false));
    }

    public function saveAttributes(int $id): ResponseInterface
    {
        return $this->withLocation($id, fn (LiveBusinessProfile $google, array $business) => $this->write($google, $business, true));
    }

    private function write(LiveBusinessProfile $google, array $business, bool $attributes): array
    {
        $input = $this->request->getJSON(true);
        if (!is_array($input) || array_is_list($input)) throw new InvalidArgumentException('Send a nonempty object of changed fields.');

        $current = $attributes ? $google->profileAttributes($business) : $google->editableProfile($business);
        $previous = $attributes ? array_intersect_key(array_column($current, 'value', 'id'), $input)
            : array_intersect_key($current + ['description' => $current['profile']['description'] ?? null,
                'openingDate' => $current['openInfo']['openingDate'] ?? null, 'status' => $current['openInfo']['status'] ?? null], $input);
        try {
            if ($attributes) {
                $result = $google->saveProfileAttributes($business, $input, $current);
            } else {
                $result = $google->saveProfileFields($business, $input, $current);
                if (empty($result['name']) || empty($result['title'])) throw new \RuntimeException('Incomplete profile readback.');
                $summary = (new BusinessProfileDiscovery())->mapLocation($result);
                db_connect()->table('businesses')->where('id', $business['id'])->update($summary);
            }
        } catch (InvalidArgumentException $error) {
            throw $error;
        } catch (Throwable $error) {
            $this->record($business, $attributes, $previous, $input, 'Google did not confirm the update.');
            throw $error;
        }
        $this->record($business, $attributes, $previous, $input, null);
        return $result;
    }

    private function record(array $business, bool $attributes, array $previous, array $changes, ?string $error): void
    {
        if (!model(ChangeHistoryModel::class)->record([
            'business_id' => $business['id'], 'google_account_id' => $business['google_account_id'],
            'action_type' => $attributes ? 'profile_attributes_updated' : 'profile_updated',
            'entity_type' => 'business', 'entity_id' => (string) $business['id'],
            'field_name' => $attributes ? 'attributes' : 'profile',
            'previous_value' => json_encode($previous ?: (object) [], JSON_THROW_ON_ERROR),
            'new_value' => json_encode($changes, JSON_THROW_ON_ERROR),
            'status' => $error ? 'failed' : 'success', 'error_details' => $error,
        ])) throw new \RuntimeException('Could not record the profile change.');
    }

    private function withLocation(int $id, callable $operation): ResponseInterface
    {
        $owner = session()->get('app_user')['sub'];
        $business = LiveBusinessProfile::ownedBusiness($id, $owner);
        if (!$business) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Business profile not found.']);
        }
        try {
            $data = $operation(LiveBusinessProfile::forBusiness($business, $owner), $business);
            return $this->response->setJSON(['success' => true, 'data' => $data]);
        } catch (InvalidArgumentException $error) {
            return $this->response->setStatusCode(422)->setJSON(['success' => false, 'message' => $error->getMessage()]);
        } catch (BusinessProfileImportFailure $error) {
            $invalid = $error->getCode() === 400;
            $reading = strtoupper($this->request->getMethod()) === 'GET';
            $message = !$invalid ? $error->getMessage() : ($reading
                ? 'Google rejected the request to load this profile information. No changes were submitted.'
                : 'Google rejected these values for this profile. Check the field values and category.');
            return $this->response->setStatusCode($invalid && !$reading ? 422 : 502)->setJSON(['success' => false, 'message' => $message]);
        } catch (Throwable) {
            return $this->response->setStatusCode(502)->setJSON([
                'success' => false, 'message' => 'The profile operation could not be confirmed. Reload the editor before retrying.',
            ]);
        }
    }
}
