<?php

// Exercises profile field validation and generated Google payloads using sample profile data.
namespace Tests\Unit;

use App\Services\ProfileAttributes;
use App\Services\ProfileFields;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ProfileEditorFieldsTest extends TestCase
{
    public function testAboutAndContactUseExplicitPartialMasks(): void
    {
        [$body, $mask] = ProfileFields::patch([
            'openingDate' => '2021-04', 'description' => 'Business description', 'phoneNumbers' => [
                'primaryPhone' => '+91 1234567890', 'additionalPhones' => ['+91 1122334455'],
            ],
            'categories' => ['primaryCategory' => 'gcid:safety_equipment_supplier', 'additionalCategories' => []],
        ], [], false);
        self::assertSame(['openInfo.openingDate', 'profile.description', 'phoneNumbers', 'categories'], $mask);
        self::assertSame(['year' => 2021, 'month' => 4], $body['openInfo']['openingDate']);
        self::assertSame(['name' => 'gcid:safety_equipment_supplier'], $body['categories']['primaryCategory']);
        self::assertSame(['+91 1122334455'], $body['phoneNumbers']['additionalPhones']);
    }

    public function testServiceOnlyTransitionClearsTheStorefrontWithItsOwnMask(): void
    {
        [$body, $mask] = ProfileFields::patch(['serviceArea' => [
            'businessType' => 'CUSTOMER_LOCATION_ONLY', 'regionCode' => 'IN',
            'places' => ['placeInfos' => [['placeName' => 'Mumbai', 'placeId' => 'ChIJexample123']]],
        ]], [], false);
        self::assertSame(['serviceArea', 'storefrontAddress'], $mask);
        self::assertArrayNotHasKey('storefrontAddress', $body);
        self::assertSame('IN', $body['serviceArea']['regionCode']);
    }

    public function testHoursSupportOvernightAndClosedExceptions(): void
    {
        $period = ['openDay' => 'MONDAY', 'closeDay' => 'TUESDAY', 'openTime' => '20:00', 'closeTime' => '02:30'];
        [$body, $mask] = ProfileFields::patch([
            'regularHours' => [$period], 'specialHours' => [['startDate' => '2026-12-25', 'closed' => true]],
            'moreHours' => [['hoursTypeId' => 'DELIVERY', 'periods' => [$period]]],
        ], ['categories' => ['primaryCategory' => ['moreHoursTypes' => [['hoursTypeId' => 'DELIVERY']]]]], false);
        self::assertSame(['regularHours', 'specialHours', 'moreHours'], $mask);
        self::assertSame(['hours' => 2, 'minutes' => 30], $body['regularHours']['periods'][0]['closeTime']);
        self::assertTrue($body['specialHours']['specialHourPeriods'][0]['closed']);
        self::assertSame('DELIVERY', $body['moreHours'][0]['hoursTypeId']);
    }

    public function testUnapprovedMapPinEditIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ProfileFields::patch(['latlng' => ['latitude' => 19.0, 'longitude' => 72.0]], [], false);
    }

    public function testAttributeMasksSetAndResetOnlySelectedAttributes(): void
    {
        $available = ProfileAttributes::describe([
            ['parent' => 'attributes/url_text_messaging', 'valueType' => 'URL'],
            ['parent' => 'attributes/has_parking', 'valueType' => 'BOOL'],
            ['parent' => 'attributes/card_types', 'valueType' => 'REPEATED_ENUM', 'valueMetadata' => [['value' => 'visa']]],
        ], [['name' => 'attributes/has_parking', 'values' => [true]]]);
        [$rows, $mask] = ProfileAttributes::patch([
            'url_text_messaging' => 'sms:+911234567890', 'has_parking' => null,
            'card_types' => ['setValues' => ['visa'], 'unsetValues' => []],
        ], $available);
        self::assertSame(['attributes/url_text_messaging', 'attributes/has_parking', 'attributes/card_types'], $mask);
        self::assertSame([['uri' => 'sms:+911234567890']], $rows[0]['uriValues']);
        self::assertSame(['visa'], $rows[1]['repeatedEnumValue']['setValues']);
        self::assertCount(2, $rows);
    }

    public function testUnavailableAttributeCannotBeWritten(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ProfileAttributes::patch(['has_parking' => true], []);
    }
}
