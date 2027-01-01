<?php

declare(strict_types=1);

namespace App\Sync;

use Psr\Clock\ClockInterface;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Only state transitions are written, so an hourly job that keeps succeeding (or keeps failing)
 * leaves the file untouched and creates no commit.
 */
final readonly class SyncStateStore
{
    public function __construct(
        private string $dataDir,
        private ClockInterface $clock,
        private Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function get(string $name): SyncState
    {
        return $this->read($name) ?? new SyncState();
    }

    public function recordSuccess(string $name): void
    {
        $current = $this->read($name);
        if (null === $current || $current->isFailing()) {
            $this->write($name, new SyncState());
        }
    }

    public function recordFailure(string $name, string $error): void
    {
        $current = $this->get($name);
        if ($current->isFailing() && $current->lastError === $error) {
            return;
        }

        $this->write($name, new SyncState($current->failingSince ?? $this->clock->now(), $error));
    }

    /**
     * @return SyncState|null null when the file is unreadable, so the next write repairs it
     */
    private function read(string $name): ?SyncState
    {
        $path = $this->path($name);
        if (!is_file($path)) {
            return new SyncState();
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR);
            if (!\is_array($data)) {
                return null;
            }
            $failingSince = $data['failingSince'] ?? null;
            $lastError = $data['lastError'] ?? null;

            return new SyncState(
                \is_string($failingSince) ? new \DateTimeImmutable($failingSince) : null,
                \is_string($lastError) ? $lastError : null,
            );
        } catch (\JsonException|\DateMalformedStringException) {
            return null;
        }
    }

    private function write(string $name, SyncState $state): void
    {
        $this->filesystem->dumpFile($this->path($name), json_encode([
            'failingSince' => $state->failingSince?->format(\DATE_ATOM),
            'lastError' => $state->lastError,
        ], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n");
    }

    private function path(string $name): string
    {
        if (1 !== preg_match('/^[a-z0-9-]+$/', $name)) {
            throw new InvalidSyncName(\sprintf('Nom de synchronisation invalide « %s ».', $name));
        }

        return $this->dataDir.'/sync/'.$name.'.json';
    }
}
