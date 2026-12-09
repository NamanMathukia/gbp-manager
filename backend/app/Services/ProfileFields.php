<?php

// Checks the editable location fields and constructs Google update masks and nested values.
namespace App\Services;

use InvalidArgumentException;

final class ProfileFields
{
    public const MASK = 'name,title,profile,categories,storefrontAddress,phoneNumbers,websiteUri,serviceArea,latlng,openInfo,regularHours,specialHours,moreHours,metadata,languageCode';
    public const DAYS = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];

    public static function patch(array $fields, array $current, bool $mapPin): array
    {
        if (!$fields) self::invalid('Choose a field to update.');
        $body = [];
        $mask = [];
        foreach ($fields as $key => $value) {
            $path = $key;
            switch ($key) {
                case 'title':
                    $body[$key] = self::string($value, 255, true);
                    break;
                case 'description':
                    $path = 'profile.description';
                    $body['profile']['description'] = self::string($value, 750);
                    break;
                case 'websiteUri':
                    $body[$key] = self::url($value);
                    break;
                case 'phoneNumbers':
                    $value = self::object($value);
                    $phones = array_map(static fn ($phone) => self::string($phone, 64, true), self::rows($value['additionalPhones'] ?? [], 2));
                    $body[$key] = ['primaryPhone' => self::string($value['primaryPhone'] ?? '', 64), 'additionalPhones' => $phones];
                    break;
                case 'categories':
                    $value = self::object($value);
                    $body[$key] = [
                        'primaryCategory' => self::category($value['primaryCategory'] ?? null),
                        'additionalCategories' => array_map(self::category(...), self::rows($value['additionalCategories'] ?? [], 9)),
                    ];
                    break;
                case 'openingDate':
                    $path = 'openInfo.openingDate';
                    if ($value !== null) {
                        $body['openInfo']['openingDate'] = self::date($value, true);
                    } else {
                        $body['openInfo'] ??= (object) [];
                    }
                    break;
                case 'status':
                    $path = 'openInfo.status';
                    if (!in_array($value, ['OPEN', 'CLOSED_TEMPORARILY', 'CLOSED_PERMANENTLY'], true)
                        || ($value === 'OPEN' && ($current['openInfo']['status'] ?? '') === 'CLOSED_PERMANENTLY'
                            && empty($current['openInfo']['canReopen']))) {
                        self::invalid('Google does not permit this opening status for this profile.');
                    }
                    if (is_object($body['openInfo'] ?? null)) $body['openInfo'] = [];
                    $body['openInfo']['status'] = $value;
                    break;
                case 'storefrontAddress':
                    if ($value === null) break;
                    $value = self::object($value);
                    $address = ['regionCode' => self::region($value['regionCode'] ?? '')];
                    foreach (['administrativeArea', 'locality', 'sublocality', 'postalCode'] as $part) {
                        $address[$part] = self::string($value[$part] ?? '', 128);
                    }
                    $address['addressLines'] = array_map(static fn ($line) => self::string($line, 255, true), self::rows($value['addressLines'] ?? [], 5));
                    $body[$key] = $address;
                    break;
                case 'serviceArea':
                    if ($value === null) break;
                    $value = self::object($value);
                    $type = $value['businessType'] ?? '';
                    if (!in_array($type, ['CUSTOMER_LOCATION_ONLY', 'CUSTOMER_AND_BUSINESS_LOCATION'], true)) {
                        self::invalid('Choose a valid service area type.');
                    }
                    $areas = array_map(static function ($item) {
                        $item = self::object($item);
                        $id = self::string($item['placeId'] ?? null, 400, true);
                        if (!preg_match('/^[A-Za-z0-9_-]+$/D', $id)) self::invalid('Enter a valid Google Place ID.');
                        return ['placeId' => $id, 'placeName' => self::string($item['placeName'] ?? null, 255, true)];
                    }, self::rows($value['places']['placeInfos'] ?? [], 20));
                    $body[$key] = ['businessType' => $type, 'places' => ['placeInfos' => $areas]];
                    if ($type === 'CUSTOMER_LOCATION_ONLY') {
                        $body[$key]['regionCode'] = self::region($current['serviceArea']['regionCode'] ?? $value['regionCode'] ?? '');
                    }
                    break;
                case 'latlng':
                    if (!$mapPin) self::invalid('Map pin edits require an approved Google API client.');
                    $value = self::object($value);
                    foreach (['latitude' => 90, 'longitude' => 180] as $part => $max) {
                        $coordinate = $value[$part] ?? null;
                        if ((!is_int($coordinate) && !is_float($coordinate)) || abs($coordinate) > $max) self::invalid('Enter valid map coordinates.');
                        $body[$key][$part] = $coordinate;
                    }
                    break;
                case 'regularHours':
                    $body[$key] = ['periods' => array_map(self::period(...), self::rows($value, 100))];
                    break;
                case 'specialHours':
                    $body[$key] = ['specialHourPeriods' => array_map(self::specialPeriod(...), self::rows($value, 100))];
                    break;
                case 'moreHours':
                    $types = array_column($current['categories']['primaryCategory']['moreHoursTypes'] ?? [], 'hoursTypeId');
                    foreach ($current['categories']['additionalCategories'] ?? [] as $category) {
                        array_push($types, ...array_column($category['moreHoursTypes'] ?? [], 'hoursTypeId'));
                    }
                    $body[$key] = array_map(static function ($row) use ($types) {
                        $row = self::object($row);
                        if (!in_array($row['hoursTypeId'] ?? null, $types, true)) self::invalid('This category does not support the selected hours type.');
                        return ['hoursTypeId' => $row['hoursTypeId'], 'periods' => array_map(self::period(...), self::rows($row['periods'] ?? [], 100))];
                    }, self::rows($value, 30));
                    if (count(array_unique(array_column($body[$key], 'hoursTypeId'))) !== count($body[$key])) self::invalid('Use one schedule per additional hours type.');
                    break;
                default:
                    self::invalid('An unsupported profile field was supplied.');
            }
            $mask[] = $path;
        }

        if (($body['serviceArea']['businessType'] ?? '') === 'CUSTOMER_LOCATION_ONLY') {
            if (isset($body['storefrontAddress'])) self::invalid('A customer-location-only business cannot display a storefront address.');
            $mask[] = 'storefrontAddress';
        }
        if (!empty($body['specialHours']['specialHourPeriods'])
            && empty(($body['regularHours'] ?? $current['regularHours'] ?? [])['periods'])) {
            self::invalid('Set regular hours before adding special hours.');
        }
        return [$body, array_values(array_unique($mask))];
    }

    public static function region(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[A-Z]{2}$/D', $value)) self::invalid('Enter a two-letter country code.');
        return $value;
    }

    private static function url(mixed $value): string
    {
        $value = self::string($value, 512);
        if ($value !== '' && (!filter_var($value, FILTER_VALIDATE_URL)
            || !in_array(parse_url($value, PHP_URL_SCHEME), ['http', 'https'], true))) self::invalid('Enter a valid website URL.');
        return $value;
    }

    private static function category(mixed $name): array
    {
        if (!is_string($name) || !preg_match('#^(?:categories/)?gcid:[a-z0-9_]+$#D', $name)) self::invalid('Select a Google business category.');
        return ['name' => str_replace('categories/', '', $name)];
    }

    private static function period(mixed $row): array
    {
        $row = self::object($row);
        foreach (['openDay', 'closeDay'] as $field) {
            if (!in_array($row[$field] ?? null, self::DAYS, true)) self::invalid('Select opening and closing days.');
        }
        return ['openDay' => $row['openDay'], 'closeDay' => $row['closeDay'],
            'openTime' => self::time($row['openTime'] ?? null), 'closeTime' => self::time($row['closeTime'] ?? null, true)];
    }

    private static function specialPeriod(mixed $row): array
    {
        $row = self::object($row);
        $period = ['startDate' => self::date($row['startDate'] ?? null)];
        if (($row['closed'] ?? false) === true) return $period + ['closed' => true];
        if (!empty($row['endDate'])) $period['endDate'] = self::date($row['endDate']);
        return $period + ['openTime' => self::time($row['openTime'] ?? null), 'closeTime' => self::time($row['closeTime'] ?? null, true)];
    }

    private static function date(mixed $text, bool $partial = false): array
    {
        if (!is_string($text) || !preg_match('/^(\d{4})-(\d{2})(?:-(\d{2}))?$/D', $text, $parts)
            || (!$partial && !isset($parts[3])) || !checkdate((int) $parts[2], (int) ($parts[3] ?? 1), (int) $parts[1])) {
            self::invalid('Enter a valid calendar date.');
        }
        return ['year' => (int) $parts[1], 'month' => (int) $parts[2]] + (isset($parts[3]) ? ['day' => (int) $parts[3]] : []);
    }

    private static function time(mixed $text, bool $end = false): array
    {
        if (!is_string($text) || (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $text) && !($end && $text === '24:00'))) {
            self::invalid('Enter hours as HH:MM.');
        }
        [$hours, $minutes] = array_map('intval', explode(':', $text));
        return ['hours' => $hours, 'minutes' => $minutes];
    }

    private static function object(mixed $value): array
    {
        if (!is_array($value) || array_is_list($value)) self::invalid('A profile field has an invalid structure.');
        return $value;
    }

    private static function rows(mixed $value, int $max): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > $max) self::invalid('A list has too many entries or an invalid format.');
        return $value;
    }

    private static function string(mixed $value, int $max, bool $required = false): string
    {
        if (!is_string($value) || mb_strlen(trim($value)) > $max || ($required && trim($value) === '')) {
            self::invalid('A profile field contains missing or invalid text.');
        }
        return trim($value);
    }

    private static function invalid(string $message): never
    {
        throw new InvalidArgumentException($message);
    }
}
