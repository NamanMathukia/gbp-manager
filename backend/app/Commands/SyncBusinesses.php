<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SyncBusinesses extends BaseCommand
{
    protected $group = 'GBP';
    protected $name = 'gbp:sync';
    protected $description = 'Scheduled Business Profile synchronization is pending live integration.';

    public function run(array $params): int
    {
        CLI::error('Scheduled synchronization is unavailable. Use Import locations in Google Accounts for an authorized read.');
        return EXIT_ERROR;
    }
}
