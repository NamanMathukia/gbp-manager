<?php

// Discovers Google accounts and locations and maps their fields to the local business summary.

namespace App\Services;

use RuntimeException;

final class BusinessProfileDiscovery
{
    public function locations(string $accessToken): array
    {
        $accounts = $this->pages(
            'https://mybusinessaccountmanagement.googleapis.com/v1/accounts',
            'accounts', $accessToken, ['pageSize' => 20], 'My Business Account Management API',
        );
        $locations = [];
        foreach ($accounts as $account) {
            $name = $account['name'] ?? '';
            if (!preg_match('#^accounts/[0-9]+$#D', $name)) {
                throw new RuntimeException('Unexpected Google account identifier.');
            }
            $items = $this->pages(
                'https://mybusinessbusinessinformation.googleapis.com/v1/' . $name . '/locations',
                'locations', $accessToken,
                ['pageSize' => 100, 'readMask' => 'name,title,categories,storefrontAddress,phoneNumbers,websiteUri,profile'],
                'My Business Business Information API',
            );
            foreach ($items as $item) {
                $resource = $item['name'] ?? '';
                if (!preg_match('#^locations/[0-9]+$#D', $resource) || empty($item['title'])) {
                    throw new RuntimeException('Unexpected Google location data.');
                }
                $locations[$resource] = $this->mapLocation($item) + ['google_parent' => $name];
            }
        }
        return array_values($locations);
    }

    public function mapLocation(array $item): array
    {
        $resource = $item['name'];
        $address = $item['storefrontAddress'] ?? [];
        return [
            'google_location_id' => $resource, 'location_name' => $item['title'],
            'primary_category' => $item['categories']['primaryCategory']['displayName'] ?? null,
            'address_line1' => $address['addressLines'][0] ?? null,
            'address_line2' => $address['addressLines'][1] ?? null,
            'city' => $address['locality'] ?? null, 'state' => $address['administrativeArea'] ?? null,
            'country' => $address['regionCode'] ?? null, 'postal_code' => $address['postalCode'] ?? null,
            'phone_number' => $item['phoneNumbers']['primaryPhone'] ?? null,
            'website_url' => $item['websiteUri'] ?? null,
            'profile_description' => $item['profile']['description'] ?? null,
        ];
    }

    private function pages(string $url, string $key, string $token, array $query, string $api): array
    {
        $http = single_service('curlrequest');
        $items = [];
        $seen = [];
        do {
            $response = $http->get($url, [
                'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
                'query' => $query, 'http_errors' => false, 'allow_redirects' => false,
                'connect_timeout' => 5, 'timeout' => 20,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw BusinessProfileImportFailure::fromGoogle($status, $response->getBody(), $api);
            }
            $body = json_decode($response->getBody(), true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($body) || !is_array($body[$key] ?? [])) {
                throw new RuntimeException('Unexpected Google response.');
            }
            array_push($items, ...($body[$key] ?? []));
            $next = $body['nextPageToken'] ?? '';
            if ($next !== '' && isset($seen[$next])) {
                throw new RuntimeException('Google repeated an import page.');
            }
            $seen[$next] = true;
            $query['pageToken'] = $next;
        } while ($next !== '');

        return $items;
    }
}
