<?php

declare(strict_types=1);

namespace App\Tests\Unit\Build;

use App\Build\CmsSettings;
use App\Command\BuildCommand;
use App\Content\ContentRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Validator\Validation;

/**
 * Runs against a throwaway project in the system temp folder: if the guard ever broke, only that copy would be lost.
 */
final class BuildOutputGuardTest extends TestCase
{
    private string $sandbox;
    private string $project;

    protected function setUp(): void
    {
        $this->sandbox = sys_get_temp_dir().'/aranha-guard-'.bin2hex(random_bytes(4));
        $this->project = $this->sandbox.'/projet';
        $fs = new Filesystem();
        $fs->mirror(\dirname(__DIR__, 3).'/tests/fixtures/content', $this->project.'/content');
        $fs->dumpFile($this->project.'/src/marqueur.txt', 'présent');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->sandbox);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dangerousOutputs(): iterable
    {
        yield 'racine du projet' => ['.'];
        yield 'dossier parent' => ['..'];
        yield 'sources' => ['src'];
        yield 'contenus par un détour' => ['build/../content'];
    }

    #[DataProvider('dangerousOutputs')]
    public function testOutputThatCouldWipeTheProjectIsRefused(string $output): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['--output' => $output]));
        self::assertStringContainsString('Dossier de sortie refusé', $tester->getDisplay());
        self::assertFileExists($this->project.'/src/marqueur.txt');
        self::assertFileExists($this->project.'/content/planning.yaml');
    }

    private function tester(): CommandTester
    {
        $command = new Command('app:build');
        $command->setCode(new BuildCommand(
            new ContentRepository($this->project.'/content', Validation::createValidator()),
            $this->project,
            $this->project.'/content',
            $this->project.'/data',
            false,
            'https://aranha.test',
            true,
            new CmsSettings('', ''),
        ));

        return new CommandTester($command);
    }
}
