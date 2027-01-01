<?php

declare(strict_types=1);

namespace App\Instagram;

/**
 * A post as stored on the site: $image is a file name inside data/instagram/.
 */
final readonly class FeedPost
{
    public function __construct(
        public string $id,
        public string $permalink,
        public string $image,
        public bool $isVideo,
        public string $caption,
        public \DateTimeImmutable $publishedAt,
    ) {
    }
}
