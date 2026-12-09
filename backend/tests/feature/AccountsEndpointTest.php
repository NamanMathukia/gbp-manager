<?php

// Checks Google account listing and ownership boundaries with local fixtures.
namespace Tests\Feature;

use Tests\Support\WorkspaceFeatureCase;

final class AccountsEndpointTest extends WorkspaceFeatureCase
{
    public function testListsOnlyOwnedAccountsWithoutExposingCredentials(): void
    {
        $accounts = $this->data($this->request('GET', 'accounts'));
        self::assertCount(1, $accounts);
        self::assertSame($this->accountId, (int) $accounts[0]['id']);
        self::assertArrayNotHasKey('access_token', $accounts[0]);
        self::assertArrayNotHasKey('refresh_token', $accounts[0]);
        self::assertSame([], $this->data($this->request('GET', 'accounts', [], 'another-owner')));
    }

    public function testCannotDisconnectAnotherWorkspaceAccount(): void
    {
        $this->request('DELETE', 'accounts/' . $this->accountId, [], 'another-owner')->assertStatus(404);
        self::assertCount(1, $this->data($this->request('GET', 'accounts')));
    }

    public function testDisconnectClearsLocalCredentials(): void
    {
        $this->data($this->request('DELETE', 'accounts/' . $this->accountId));
        self::assertSame([], $this->data($this->request('GET', 'accounts')));
        $saved = $this->fixtureDb->table('google_accounts')->where('id', $this->accountId)->get()->getRowArray();
        self::assertSame('revoked', $saved['status']);
        self::assertSame('', $saved['access_token']);
    }
}
