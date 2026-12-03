<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class PublishScheduledPosts extends BaseCommand
{
    protected $group = 'GBP';
    protected $name = 'gbp:publish-posts';
    protected $description = 'Scheduled Business Profile publication is pending live integration.';

    public function run(array $params): int
    {
        CLI::error('Scheduled publication is unavailable until the authorized Google publishing endpoint is integrated.');
        return EXIT_ERROR;
    }
}
