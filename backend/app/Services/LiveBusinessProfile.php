<?php

// Makes authenticated Google requests for one account and rechecks workspace ownership before selecting a connection.
namespace App\Services;

use App\Models\GoogleAccountModel;
use CodeIgniter\HTTP\CURLRequest;
use RuntimeException;

final class LiveBusinessProfile
{
    private const INFORMATION = 'https://mybusinessbusinessinformation.googleapis.com/v1/';
    private const INFORMATION_ALPHA = 'https://mybusinessbusinessinformation.googleapis.com/v1alpha/';
    private const PERFORMANCE = 'https://businessprofileperformance.googleapis.com/v1/';
    private const MY_BUSINESS = 'https://mybusiness.googleapis.com/v4/';
    private const MASK = 'name,title,categories,storefrontAddress,phoneNumbers,websiteUri,profile';
    private ?string $token = null;

    public function __construct(private array $account, private ?CURLRequest $http = null)
    {
    }

    public static function ownedBusiness(int $id, string $owner): ?array
    {
        return db_connect()->table('businesses')
            ->select('businesses.*')->join('google_accounts', 'google_accounts.id = businesses.google_account_id')
            ->where('google_accounts.owner_sub', $owner)->where('google_accounts.status', 'active')
            ->where('businesses.id', $id)->get()->getRowArray();
    }

    public static function forBusiness(array $business, string $owner): self
    {
        $account = model(GoogleAccountModel::class)->where('owner_sub', $owner)->where('status', 'active')
            ->find($business['google_account_id']);
        if (!$account) {
            throw new RuntimeException('Reconnect the Google account for this location.');
        }
        return new self($account);
    }

    public function location(array $business): array
    {
        return $this->mapLocation($this->request('GET', self::INFORMATION . $this->locationName($business),
            ['readMask' => self::MASK]));
    }

    public function performance(array $business, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $metrics = [
            'BUSINESS_IMPRESSIONS_DESKTOP_MAPS', 'BUSINESS_IMPRESSIONS_DESKTOP_SEARCH',
            'BUSINESS_IMPRESSIONS_MOBILE_MAPS', 'BUSINESS_IMPRESSIONS_MOBILE_SEARCH',
            'MESSAGING_CLICKS', 'BUSINESS_DIRECTION_REQUESTS', 'CALL_CLICKS', 'WEBSITE_CLICKS',
            'BUSINESS_BOOKINGS', 'BUSINESS_FOOD_MENU_CLICKS',
        ];
        // Google expects repeated dailyMetrics keys without PHP array brackets.
        $query = implode('&', array_map(static fn ($metric) => 'dailyMetrics=' . $metric, $metrics));
        $range = [];
        foreach (['start_date' => $start, 'end_date' => $end] as $key => $date) {
            foreach (['year' => 'Y', 'month' => 'n', 'day' => 'j'] as $part => $format) {
                $range["dailyRange.$key.$part"] = $date->format($format);
            }
        }
        $url = self::PERFORMANCE . $this->locationName($business);
        return $this->request('GET', $url . ':fetchMultiDailyMetricsTimeSeries?' . $query . '&' . http_build_query($range), []);
    }

    public function performanceKeywords(array $business, \DateTimeImmutable $start, \DateTimeImmutable $end, string $pageToken): array
    {
        $query = [
            'monthlyRange.start_month.year' => $start->format('Y'), 'monthlyRange.start_month.month' => $start->format('n'),
            'monthlyRange.end_month.year' => $end->format('Y'), 'monthlyRange.end_month.month' => $end->format('n'),
            'pageSize' => 100,
        ];
        if ($pageToken !== '') $query['pageToken'] = $pageToken;
        $url = self::PERFORMANCE . $this->locationName($business);
        return $this->request('GET', $url . '/searchkeywords/impressions/monthly', $query);
    }

    public function editableProfile(array $business): array
    {
        return $this->request('GET', self::INFORMATION . $this->locationName($business), ['readMask' => ProfileFields::MASK]);
    }

    public function saveProfileFields(array $business, array $fields, array $current, ?callable $submitted = null): array
    {
        [$body, $mask] = ProfileFields::patch($fields, $current, self::allowsMapPin());
        $resource = $this->locationName($business);
        $this->request('PATCH', self::INFORMATION . $resource, ['updateMask' => implode(',', $mask)], ['name' => $resource] + $body);
        if ($submitted) $submitted();
        return $this->editableProfile($business);
    }

    public static function allowsMapPin(): bool
    {
        return filter_var(env('google.allowMapPinEdits', false), FILTER_VALIDATE_BOOL);
    }

    public function findCategories(string $term, string $region): array
    {
        return $this->request('GET', self::INFORMATION . 'categories', [
            'regionCode' => ProfileFields::region($region), 'languageCode' => 'en',
            'filter' => 'displayName=' . $term, 'view' => 'BASIC', 'pageSize' => 30,
        ])['categories'] ?? [];
    }

    public function locationAttributes(array $business): array
    {
        $resource = $this->locationName($business) . '/attributes';
        return $this->request('GET', self::INFORMATION . $resource, [])['attributes'] ?? [];
    }

    public function profileAttributes(array $business): array
    {
        $resource = $this->locationName($business);
        $existing = $this->locationAttributes($business);
        $query = ['parent' => $resource, 'pageSize' => 100];
        $definitions = [];
        $seen = [];
        do {
            $response = $this->request('GET', self::INFORMATION . 'attributes', $query);
            array_push($definitions, ...($response['attributeMetadata'] ?? []));
            $token = $response['nextPageToken'] ?? '';
            if ($token !== '' && isset($seen[$token])) throw new RuntimeException('Google repeated an attribute page.');
            $seen[$token] = true;
            if ($token !== '') $query['pageToken'] = $token;
        } while ($token !== '');

        return ProfileAttributes::describe($definitions, $existing);
    }

    public function saveProfileAttributes(array $business, array $changes, array $current, ?callable $submitted = null): array
    {
        [$attributes, $mask] = ProfileAttributes::patch($changes, $current);
        $resource = $this->locationName($business) . '/attributes';
        $this->request('PATCH', self::INFORMATION . $resource, ['attributeMask' => implode(',', $mask)],
            ['name' => $resource, 'attributes' => $attributes]);
        if ($submitted) $submitted();
        return $this->profileAttributes($business);
    }

    public function patchLocation(array $business, array $fields, ?callable $submitted = null): array
    {
        $mapping = ProfileEditConfirmation::LEGACY_PATHS;
        $body = ['name' => $this->locationName($business)];
        $mask = [];
        foreach ($fields as $field => $value) {
            $path = $mapping[$field];
            $mask[] = $path;
            if ($field === 'profile_description') {
                $body['profile'] = ['description' => $value];
            } elseif ($field === 'phone_number') {
                $body['phoneNumbers'] = ['primaryPhone' => $value];
            } else {
                $body[$path] = $value;
            }
        }
        $this->request('PATCH', self::INFORMATION . $body['name'], ['updateMask' => implode(',', $mask)], $body);
        if ($submitted) $submitted();
        return $this->location($business);
    }

    public function profileEditStatus(array $business, bool $attributes): array
    {
        $resource = $this->locationName($business) . ($attributes ? '/attributes' : '');
        // The extended view contains consumer-facing values and moderation state for the same location.
        $response = $this->request('GET', self::INFORMATION_ALPHA . $resource . ':getExtended', []);
        if (!$attributes) {
            return $response;
        }
        $entries = [];
        foreach (($response['extendedAttributes'] ?? []) as $entry) {
            $name = $entry['attributeProvidedByMerchant']['name'] ?? $entry['attributeSeenByConsumers']['name'] ?? '';
            if (preg_match('#^attributes/[a-z0-9_]+$#D', $name)) {
                $entries[$name] = $entry;
            }
        }
        return $entries;
    }

    public function googleUpdates(array $business): array
    {
        $result = $this->request('GET', self::INFORMATION . $this->locationName($business) . ':googleUpdated',
            ['readMask' => self::MASK]);
        $map = [
            'title' => 'location_name', 'websiteUri' => 'website_url', 'website_uri' => 'website_url',
            'phoneNumbers' => 'phone_number', 'phoneNumbers.primaryPhone' => 'phone_number',
            'phone_numbers' => 'phone_number', 'phone_numbers.primary_phone' => 'phone_number',
            'profile' => 'profile_description', 'profile.description' => 'profile_description',
        ];
        $values = $this->mapLocation($result['location'] ?? []);
        $changes = [];
        foreach (explode(',', $result['diffMask'] ?? '') as $field) {
            if (isset($map[$field])) {
                $key = $map[$field];
                $changes[$key] = $values[$key] ?? '';
            }
        }
        return ['changes' => $changes, 'diff_mask' => $result['diffMask'] ?? '', 'pending_mask' => $result['pendingMask'] ?? ''];
    }

    public function profilePhotos(array $business, bool $customers, string $pageToken): array
    {
        $query = ['pageSize' => 40];
        if ($pageToken !== '') $query['pageToken'] = $pageToken;
        $url = self::MY_BUSINESS . $this->parent($business) . '/media' . ($customers ? '/customers' : '');
        $page = $this->request('GET', $url, $query);
        $photos = [];
        foreach (($page['mediaItems'] ?? []) as $item) {
            if (($item['mediaFormat'] ?? '') === 'PHOTO' && !empty($item['name'])) {
                $photos[] = self::photo($item);
            }
        }
        return ['photos' => $photos, 'next_page_token' => $page['nextPageToken'] ?? null];
    }

    public function uploadProfilePhoto(array $business, string $bytes, string $mime, string $category): array
    {
        $media = self::MY_BUSINESS . $this->parent($business) . '/media';
        $reference = $this->request('POST', $media . ':startUpload', [])['resourceName'] ?? null;
        if (!is_string($reference) || strlen($reference) > 2048 || !preg_match('#^[a-zA-Z0-9._=+/-]+$#D', $reference)) {
            throw new RuntimeException('Google did not return a valid photo upload reference.');
        }
        $segments = explode('/', $reference);
        if (array_intersect($segments, ['', '.', '..'])) {
            throw new RuntimeException('Google did not return a valid photo upload reference.');
        }
        // Send the file bytes to Google's fixed upload origin, never to a URL returned by the API.
        $upload = 'https://mybusiness.googleapis.com/upload/v1/media/' . implode('/', array_map(rawurlencode(...), $segments));
        $this->request('POST', $upload, ['upload_type' => 'media'], $bytes, $mime);
        $item = $this->request('POST', $media, [], [
            'mediaFormat' => 'PHOTO', 'locationAssociation' => ['category' => $category],
            'dataRef' => ['resourceName' => $reference],
        ]);
        if (!is_string($item['name'] ?? null) || $item['name'] === '') {
            throw new RuntimeException('Google did not confirm the photo submission.');
        }
        return self::photo($item);
    }

    private static function photo(array $item): array
    {
        return [
            'id' => $item['name'],
            'url' => self::photoUrl($item['googleUrl'] ?? null),
            'thumbnail_url' => self::photoUrl($item['thumbnailUrl'] ?? null),
            'category' => $item['locationAssociation']['category'] ?? null,
            'description' => $item['description'] ?? null,
            'contributor' => $item['attribution']['profileName'] ?? null,
            'created_at' => $item['createTime'] ?? null,
        ];
    }

    private static function photoUrl(mixed $url): ?string
    {
        return is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https'
            && parse_url($url, PHP_URL_USER) === null ? $url : null;
    }

    public function reviews(array $business): array
    {
        $url = self::MY_BUSINESS . $this->parent($business) . '/reviews';
        $reviews = [];
        $seen = [];
        $next = '';
        do {
            $query = ['pageSize' => 50];
            if ($next !== '') {
                $query['pageToken'] = $next;
            }
            $page = $this->request('GET', $url, $query);
            array_push($reviews, ...($page['reviews'] ?? []));
            $next = $page['nextPageToken'] ?? '';
            if ($next !== '' && isset($seen[$next])) {
                throw new RuntimeException('Google repeated a review page.');
            }
            $seen[$next] = true;
        } while ($next !== '');
        return $reviews;
    }

    public function review(array $business, string $id): array
    {
        return $this->request('GET', $this->reviewUrl($business, $id), []);
    }

    public function reply(array $business, string $id, string $comment): array
    {
        return $this->request('PUT', $this->reviewUrl($business, $id) . '/reply', [], ['comment' => $comment]);
    }

    private function reviewUrl(array $business, string $id): string
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $id)) {
            throw new RuntimeException('Reimport reviews to repair this review identifier.');
        }
        return self::MY_BUSINESS . $this->parent($business) . '/reviews/' . $id;
    }

    public function publish(array $business, array $post): string
    {
        $details = json_decode($post['post_details'] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $body = LocalPostContent::googleBody($post, $details);
        $result = $this->request('POST', self::MY_BUSINESS . $this->parent($business) . '/localPosts', [], $body);
        if (!is_string($result['name'] ?? null) || $result['name'] === '') {
            throw new RuntimeException('Google did not return a post identifier. Check the location before retrying.');
        }
        return $result['name'];
    }

    public function localPosts(array $business, string $pageToken): array
    {
        $query = ['pageSize' => 50];
        if ($pageToken !== '') {
            $query['pageToken'] = $pageToken;
        }
        return $this->request('GET', $this->localPostUrl($business), $query);
    }

    public function localPost(array $business, string $id): array
    {
        return $this->request('GET', $this->localPostUrl($business, $id), []);
    }

    public function updateLocalPost(array $business, string $id, array $fields): array
    {
        return $this->request('PATCH', $this->localPostUrl($business, $id),
            ['updateMask' => implode(',', array_keys($fields))], $fields);
    }

    public function deleteLocalPost(array $business, string $id): void
    {
        $this->request('DELETE', $this->localPostUrl($business, $id), []);
    }

    private function localPostUrl(array $business, ?string $id = null): string
    {
        if ($id !== null && !preg_match('/^[A-Za-z0-9_-]{1,200}$/D', $id)) {
            throw new RuntimeException('Invalid Google post identifier.');
        }
        return self::MY_BUSINESS . $this->parent($business) . '/localPosts' . ($id === null ? '' : '/' . $id);
    }

    private function mapLocation(array $item): array
    {
        if (empty($item['name']) || empty($item['title'])) {
            throw new RuntimeException('Google returned an incomplete location.');
        }
        return (new BusinessProfileDiscovery())->mapLocation($item);
    }

    private function locationName(array $business): string
    {
        if (!preg_match('#^locations/[0-9]+$#D', $business['google_location_id'] ?? '')) {
            throw new RuntimeException('Import this location from Google first.');
        }
        return $business['google_location_id'];
    }

    private function parent(array $business): string
    {
        if (!preg_match('#^accounts/[0-9]+$#D', $business['google_parent'] ?? '')) {
            throw new RuntimeException('Reimport locations to discover their Google Business Profile account.');
        }
        return $business['google_parent'] . '/' . $this->locationName($business);
    }

    private function accessToken(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }

        $auth = new GoogleAuthService();
        if (strtotime($this->account['token_expires_at'] ?? '') < time() + 60) {
            if (empty($this->account['refresh_token'])) {
                throw new RuntimeException('Reconnect the Google account to renew access.');
            }
            $credentials = $auth->refreshAccessToken($this->account['refresh_token']);
            $db = db_connect();
            // Refresh only the encrypted token version this request read. A concurrent reconnect can replace it.
            $db->table('google_accounts')->where('id', $this->account['id'])
                ->where('owner_sub', $this->account['owner_sub'])->where('status', 'active')
                ->where('access_token', $this->account['access_token'])->update($credentials);
            if ($db->affectedRows() !== 1) {
                throw new RuntimeException('The Google connection changed. Retry the operation.');
            }
            $this->account = array_replace($this->account, $credentials);
        }
        return $this->token = $auth->decryptToken($this->account['access_token']);
    }

    private function request(
        string $method, string $url, array $query, array|string|null $body = null, ?string $contentType = null,
    ): array
    {
        $options = ['headers' => ['Authorization' => 'Bearer ' . $this->accessToken(), 'Accept' => 'application/json'],
            'query' => $query, 'http_errors' => false, 'allow_redirects' => false, 'connect_timeout' => 5, 'timeout' => 20];
        if (is_string($body)) {
            $options['headers']['Content-Type'] = $contentType ?? 'application/octet-stream';
            $options['body'] = $body;
            $options['timeout'] = 60;
        } elseif ($body !== null) {
            $options['json'] = $body;
        }
        $response = ($this->http ?? single_service('curlrequest'))->request($method, $url, $options);
        $status = $response->getStatusCode();
        if ($status >= 300) {
            $api = match (true) {
                str_starts_with($url, self::PERFORMANCE) => 'Business Profile Performance API',
                str_starts_with($url, self::INFORMATION), str_starts_with($url, self::INFORMATION_ALPHA) => 'My Business Business Information API',
                default => 'Google My Business API',
            };
            throw BusinessProfileImportFailure::fromGoogle($status, $response->getBody(), $api,
                str_contains($url, '/localPosts'));
        }
        $responseBody = $response->getBody();
        return is_string($body) || $status === 204 || $responseBody === null || $responseBody === ''
            ? [] : json_decode($responseBody, true, flags: JSON_THROW_ON_ERROR);
    }
}
