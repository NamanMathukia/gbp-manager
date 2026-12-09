<?php

// Find due UTC schedules and ask PostPublication to claim and dispatch each post.
namespace App\Commands;

use App\Services\PostPublication;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

final class PublishScheduledPosts extends BaseCommand
{
    protected $group = 'GBP';
    protected $name = 'gbp:publish-posts';
    protected $description = 'Publish due Google Business Profile posts.';

    public function run(array $params): int
    {
        $db = db_connect();
        $posts = $db->table('posts')->select('id, owner_sub')->where('owner_sub IS NOT NULL')
            ->where('status', 'scheduled')->where('scheduled_at <=', gmdate('Y-m-d H:i:s'))
            ->orderBy('scheduled_at')->limit(50)->get()->getResultArray();
        $publisher = new PostPublication();
        $failed = 0;
        foreach ($posts as $post) {
            try {
                $result = $publisher->publish((int) $post['id'], $post['owner_sub'], true);
                $failed += (int) (($result['status'] ?? null) === 'failed');
            } catch (\InvalidArgumentException $error) {
                $failed++;
                CLI::error('Post ' . $post['id'] . ': ' . $error->getMessage());
            } catch (Throwable) {
                $db->transRollback();
                $db->resetTransStatus();
                $failed++;
                CLI::error('Could not confirm publication for post ' . $post['id'] . '. Check Google and Change History.');
            }
        }
        CLI::write(sprintf('Checked %d due posts. %d failed or could not be confirmed.', count($posts), $failed));
        return $failed ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
