<?php

declare(strict_types=1);

namespace App\Sync;

final readonly class SyncState
{
    public function __construct(
        public ?\DateTimeImmutable $failingSince = null,
        public ?string $lastError = null,
    ) {
    }

    public function isFailing(): bool
    {
        return null !== $this->failingSince;
    }

    public function isFailingLongerThan(\DateInterval $threshold, \DateTimeImmutable $now): bool
    {
        return null !== $this->failingSince && $this->failingSince->add($threshold) <= $now;
    }
}
