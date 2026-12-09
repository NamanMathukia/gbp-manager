<?php

// Checks authentication and authorization at the entry points for live workflows.
namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class LiveWorkflowAccessTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testNewWorkspaceGetsPrivateDefaultsAndEmptyPosts(): void
    {
        $session = $this->identity();
        $posts = $this->withSession($session)->get('api/v1/posts');
        $posts->assertStatus(200);
        self::assertSame([], json_decode($posts->getJSON(), true)['data']);
        $settings = $this->withSession($session)->get('api/v1/settings');
        $settings->assertStatus(200);
        self::assertSame(['ai_dry_run' => true, 'ai_allowed_ratings' => [4, 5],
            'auto_sync_enabled' => false, 'sync_interval_minutes' => 60], json_decode($settings->getJSON(), true)['data']);
    }

    public function testWorkspaceCannotImportOrPublishForUnknownResources(): void
    {
        foreach (['businesses/2147483647/reviews/import', 'posts/2147483647/publish-now'] as $path) {
            $this->withSession($this->identity())->withHeaders(['X-CSRF-Token' => 'local-test-csrf'])
                ->post('api/v1/' . $path)->assertStatus(404);
        }
    }

    public function testWorkspaceCannotEnableLiveAiRepliesOrLowRatings(): void
    {
        $this->withSession($this->identity())->withHeaders(['X-CSRF-Token' => 'local-test-csrf'])
            ->withBodyFormat('json')->put('api/v1/settings', [
                'auto_sync_enabled' => false, 'sync_interval_minutes' => 60,
                'ai_dry_run' => false, 'ai_allowed_ratings' => [1, 2, 3],
            ])->assertStatus(422);
    }

    private function identity(): array
    {
        return ['app_user' => ['sub' => 'unassigned-test-' . bin2hex(random_bytes(12)), 'email' => 'test@example.test',
            'name' => 'Workspace test'], 'app_csrf' => 'local-test-csrf'];
    }
}
