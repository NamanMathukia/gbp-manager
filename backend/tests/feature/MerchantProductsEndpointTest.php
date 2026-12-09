<?php

namespace Tests\Feature;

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
}
