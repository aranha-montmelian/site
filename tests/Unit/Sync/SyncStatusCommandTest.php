<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync;

use App\Command\SyncStatusCommand;
use App\Sync\SyncStateStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class SyncStatusCommandTest extends TestCase
{
    private string $dir;
    private MockClock $clock;
    private SyncStateStore $store;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/aranha-status-'.bin2hex(random_bytes(4));
        $this->clock = new MockClock('2026-12-24 10:00:00', 'UTC');
        $this->store = new SyncStateStore($this->dir.'/data', $this->clock);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testWorkingSyncReturnsOk(): void
    {
        $tester = $this->tester();

        self::assertSame(SyncStatusCommand::OK, $tester->execute(['name' => 'instagram']));
        self::assertStringContainsString('fonctionne', $tester->getDisplay());
    }

    public function testRecentFailureDoesNotAlertYet(): void
    {
        $this->store->recordFailure('instagram', 'Instagram est injoignable.');
        $this->clock->modify('+23 hours');

        self::assertSame(SyncStatusCommand::FAILING, $this->tester()->execute(['name' => 'instagram']));
    }

    public function testFailureLongerThanADayAlertsWithInstructions(): void
    {
        $this->store->recordFailure('instagram', 'La clé Instagram est invalide ou expirée.');
        $this->clock->modify('+25 hours');
        $tester = $this->tester();

        self::assertSame(SyncStatusCommand::ALERT, $tester->execute(['name' => 'instagram', '--markdown' => true]));
        $body = $tester->getDisplay();
        self::assertStringContainsString('en panne depuis le **24/12/2026 à 11h00**', $body);
        self::assertStringContainsString('La clé Instagram est invalide ou expirée.', $body);
        self::assertStringContainsString('NOTICE-CLUB.md', $body);
    }

    public function testUnknownSyncIsNeverReportedAsWorking(): void
    {
        $tester = $this->tester();

        self::assertSame(SyncStatusCommand::UNKNOWN, $tester->execute(['name' => 'instagam']));
        self::assertStringContainsString('inconnue', $tester->getDisplay());
    }

    private function tester(): CommandTester
    {
        $command = new Command('app:sync:status');
        $command->setCode(new SyncStatusCommand($this->store, $this->clock));

        return new CommandTester($command);
    }
}
