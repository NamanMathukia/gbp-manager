<?php

namespace Tests\Feature;

use App\Services\GoogleAuthService;
use CodeIgniter\HTTP\CURLRequest;
use Config\Services;
use Tests\Support\WorkspaceFeatureCase;

final class MerchantProductsEndpointTest extends WorkspaceFeatureCase
{
    public function testDeclinedConsentSurvivesTheCallbackAndRemainsWorkspaceScoped(): void
    {
        $endpoint = 'businesses/' . $this->businessId . '/products';
        self::assertSame('needed', $this->data($this->request('GET', $endpoint))['status']);

        $session = [
            'app_user' => ['sub' => $this->owner],
            'merchant_oauth' => ['state' => 'fixture-state', 'verifier' => 'fixture', 'id' => $this->businessId,
                'owner' => $this->owner, 'expires' => time() + 600],
        ];
        $this->withSession($session)->get('api/v1/merchant/callback?state=wrong&error=access_denied')->assertRedirect();
        self::assertNull($this->fixtureDb->table('merchant_connections')->where('owner_sub', $this->owner)->get()->getRowArray());
        $this->withSession($session)->get('api/v1/merchant/callback?state=fixture-state&error=access_denied')->assertRedirect();
        self::assertSame('declined', $this->data($this->request('GET', $endpoint))['status']);
        $this->request('GET', $endpoint, [], 'another-owner')->assertStatus(404);
    }
    public function testConnectedWorkspaceListsAndWritesOnlyToItsLinkedCatalog(): void
    {
        config('Encryption')->key = random_bytes(32);
        $this->fixtureDb->table('businesses')->where('id', $this->businessId)->update(['google_parent' => 'accounts/123']);
        $this->fixtureDb->table('merchant_connections')->insert([
            'owner_sub' => $this->owner, 'status' => 'connected',
            'access_token' => (new GoogleAuthService())->encryptToken('fixture-token'),
            'token_expires_at' => gmdate('Y-m-d H:i:s', time() + 3600),
        ]);

        $source = ['name' => 'accounts/456/dataSources/12', 'input' => 'API', 'primaryProductDataSource' => []];
        $product = ['name' => 'accounts/456/products/en~IN~SKU1', 'offerId' => 'SKU1', 'dataSource' => $source['name']];
        $path = 'https://merchantapi.googleapis.com/';
        $calls = [];
        $exists = false;
        $http = $this->createMock(CURLRequest::class);
        $http->method('request')->willReturnCallback(function ($verb, $url, $options) use (&$calls, &$exists, $source, $product, $path) {
            $calls[] = [$verb, $url, $options];
            $status = 200;
            $data = match ([$verb, str_replace($path, '', $url)]) {
                ['GET', 'accounts/v1/accounts'] => ['accounts' => [['name' => 'accounts/456', 'accountName' => 'Fixture catalog']]],
                ['GET', 'accounts/v1/accounts/456/services'] => ['accountServices' => [[
                    'externalAccountId' => '123', 'provider' => 'providers/GOOGLE_BUSINESS_PROFILE',
                    'handshake' => ['approvalState' => 'ESTABLISHED'], 'localListingManagement' => [],
                ]]],
                ['GET', 'accounts/v1/accounts/999/services'] => ['accountServices' => []],
                ['GET', 'products/v1/accounts/456/products'] => ['products' => [$product]],
                ['GET', 'datasources/v1/accounts/456/dataSources'] => ['dataSources' => [$source]],
                ['GET', 'datasources/v1/accounts/456/dataSources/12'] => $source,
                ['GET', 'products/v1/accounts/456/products/ZW5-SU5-U0tVMQ'] => $exists ? $product : null,
                ['POST', 'products/v1/accounts/456/productInputs:insert'] => $product,
                ['PATCH', 'products/v1/accounts/456/productInputs/ZW5-SU5-U0tVMQ'] => $product,
                default => throw new \LogicException('Unexpected Merchant request'),
            };
            if ($data === null) {
                $status = 404;
                $data = ['error' => ['status' => 'NOT_FOUND']];
            }
            if ($verb === 'POST') $exists = true;
            return single_service('response')->setStatusCode($status)->setJSON($data);
        });
        Services::injectMock('curlrequest', $http);
        try {
            $endpoint = 'businesses/' . $this->businessId . '/products';
            $catalogs = $this->data($this->request('GET', $endpoint));
            self::assertSame([['name' => 'accounts/456', 'label' => 'Fixture catalog']], $catalogs['accounts']);
            $catalog = $this->data($this->request('GET', $endpoint . '?account=accounts%2F456'));
            self::assertSame([$product], $catalog['products']);
            self::assertSame($source['name'], $catalog['sources'][0]['name']);

            $input = ['account' => 'accounts/456', 'dataSource' => $source['name'], 'offerId' => 'SKU1',
                'contentLanguage' => 'en', 'feedLabel' => 'IN', 'currency' => 'INR', 'price' => '199.95',
                'title' => 'Fixture product', 'description' => 'Fixture description', 'category' => 'Accessories',
                'availability' => 'IN_STOCK', 'link' => 'https://example.test/product', 'imageLink' => 'https://example.test/photo.jpg'];
            $this->request('POST', $endpoint, array_replace($input, ['account' => 'accounts/999']))->assertStatus(403);
            $this->request('POST', $endpoint, $input)->assertStatus(201);
            $this->request('PUT', $endpoint, array_replace($input, ['title' => 'Edited fixture']))->assertStatus(200);

            $writes = array_values(array_filter($calls, static fn ($call) => $call[0] !== 'GET'));
            self::assertSame(['POST', 'PATCH'], array_column($writes, 0));
            self::assertSame('Bearer fixture-token', $writes[0][2]['headers']['Authorization']);
            self::assertSame('199950000', $writes[0][2]['json']['productAttributes']['price']['amountMicros']);
            self::assertSame($source['name'], $writes[1][2]['query']['dataSource']);
            self::assertStringContainsString('productAttributes.title', $writes[1][2]['query']['updateMask']);
            self::assertSame('Edited fixture', $writes[1][2]['json']['productAttributes']['title']);
        } finally {
            Services::resetSingle('curlrequest');
        }
    }
}
