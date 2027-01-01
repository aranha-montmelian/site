<?php

declare(strict_types=1);

namespace App\Instagram;

final readonly class RefreshedToken
{
    public function __construct(
        #[\SensitiveParameter] public string $value,
        public int $expiresInSeconds,
    ) {
    }
}
