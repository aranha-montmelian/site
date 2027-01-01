<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync;

use App\Sync\InvalidSyncName;
use App\Sync\SyncStateStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;

final class SyncStateStoreTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/aranha-state-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testFailureKeepsItsStartDateAndSuccessClearsIt(): void
    {
        $clock = new MockClock('2026-12-24 10:00:00');
        $store = new SyncStateStore($this->dir.'/data', $clock);

        $store->recordSuccess('instagram');
        self::assertFileDoesNotExist($this->dir.'/data/sync/instagram.json');

        $store->recordFailure('instagram', 'panne');
        $clock->modify('+5 hours');
        $store->recordFailure('instagram', 'panne');

        $state = $store->get('instagram');
        self::assertEquals(new \DateTimeImmutable('2026-12-24 10:00:00'), $state->failingSince);
        self::assertFalse($state->isFailingLongerThan(new \DateInterval('PT24H'), $clock->now()));
        $clock->modify('+20 hours');
        self::assertTrue($state->isFailingLongerThan(new \DateInterval('PT24H'), $clock->now()));

        $store->recordSuccess('instagram');
        self::assertFalse($store->get('instagram')->isFailing());
    }

    public function testUnreadableStateIsRepairedOnSuccess(): void
    {
        $store = new SyncStateStore($this->dir.'/data', new MockClock());
        $path = $this->dir.'/data/sync/instagram.json';
        (new Filesystem())->dumpFile($path, '{pas du json');

        self::assertFalse($store->get('instagram')->isFailing());
        $store->recordSuccess('instagram');

        self::assertJsonStringEqualsJsonString('{"failingSince": null, "lastError": null}', (string) file_get_contents($path));
    }

    public function testNameCannotEscapeTheSyncFolder(): void
    {
        $this->expectException(InvalidSyncName::class);

        (new SyncStateStore($this->dir.'/data', new MockClock()))->get('../instagram');
    }

    public function testRepeatedIdenticalFailureDoesNotRewriteTheFile(): void
    {
        $clock = new MockClock('2026-12-24 10:00:00');
        $store = new SyncStateStore($this->dir.'/data', $clock);
        $store->recordFailure('instagram', 'panne');
        $path = $this->dir.'/data/sync/instagram.json';
        touch($path, 1);
        clearstatcache();

        $store->recordFailure('instagram', 'panne');
        clearstatcache();

        self::assertSame(1, filemtime($path));
    }
}
