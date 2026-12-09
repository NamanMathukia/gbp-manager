<?php

// Entry point for explicitly authorized automatic review replies in the first-party workspace.
namespace App\Commands;

use App\Services\AutomaticReviewReplies;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

final class ReplyToReviews extends BaseCommand
{
    protected $group = 'GBP';
    protected $name = 'gbp:reply-reviews';
    protected $description = 'Import reviews and publish opted-in 4- and 5-star replies for the project owner.';

    public function run(array $params): int
    {
        $result = (new AutomaticReviewReplies())->run((string) env('reviews.automaticOwnerSub', ''));
        CLI::write(sprintf('Review import checked %d locations, published %d replies, %d failures.',
            $result['locations'], $result['published'], $result['failed']));
        return $result['failed'] ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
