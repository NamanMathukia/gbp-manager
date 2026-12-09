<?php

// Checks that workspace preference reads and writes stay scoped to the signed-in owner.
namespace Tests\Feature;

use Tests\Support\WorkspaceFeatureCase;

final class SettingsEndpointTest extends WorkspaceFeatureCase
{
    public function testSyncPreferencesPersistForTheCurrentWorkspace(): void
    {
        $update = ['auto_sync_enabled' => true, 'sync_interval_minutes' => 120];
        $this->data($this->request('PUT', 'settings', $update));
        $stored = $this->data($this->request('GET', 'settings'));
        self::assertTrue($stored['auto_sync_enabled']);
        self::assertSame(120, $stored['sync_interval_minutes']);
        self::assertTrue($stored['ai_dry_run']);
        self::assertFalse($this->data($this->request('GET', 'settings', [], 'another-owner'))['auto_sync_enabled']);
    }
}
