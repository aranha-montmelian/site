<?php

declare(strict_types=1);

namespace App\Instagram;

final readonly class InstagramFeed
{
    /**
     * @param list<FeedPost> $posts
     */
    public function __construct(
        public array $posts,
        public ?\DateTimeImmutable $tokenRefreshedAt,
    ) {
    }
}
