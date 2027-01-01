<?php

declare(strict_types=1);

namespace App\Instagram;

final readonly class InstagramSyncResult
{
    public function __construct(
        public int $postCount,
        public bool $tokenRefreshed,
    ) {
    }
}
