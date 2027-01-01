<?php

declare(strict_types=1);

namespace App\Instagram;

final readonly class InstagramPost
{
    public function __construct(
        public string $id,
        public string $permalink,
        public string $imageUrl,
        public bool $isVideo,
        public string $caption,
        public \DateTimeImmutable $publishedAt,
    ) {
    }
}
