<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Recette build (SITE_INDEXABLE=0): it must never be referenced by search engines.
 */
final class BuildNotIndexableTest extends KernelTestCase
{
    private string $out;

    protected function setUp(): void
    {
        $_SERVER['SITE_INDEXABLE'] = $_ENV['SITE_INDEXABLE'] = '0';
        $this->out = sys_get_temp_dir().'/aranha-recette-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $_SERVER['SITE_INDEXABLE'] = $_ENV['SITE_INDEXABLE'] = '1';
        (new Filesystem())->remove($this->out);
        parent::tearDown();
    }

    public function testRecetteBuildIsMarkedNoindexEverywhere(): void
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('app:build'));
        $tester->execute(['--output' => $this->out]);
        $tester->assertCommandIsSuccessful($tester->getDisplay());

        self::assertStringContainsString('Site non indexable', $tester->getDisplay());
        self::assertStringStartsWith("/*\n  X-Robots-Tag: noindex, nofollow\n", (string) file_get_contents($this->out.'/_headers'));
        self::assertStringContainsString('<meta name="robots" content="noindex, nofollow">', (string) file_get_contents($this->out.'/index.html'));
        self::assertStringNotContainsString('Sitemap:', (string) file_get_contents($this->out.'/robots.txt'));
        self::assertFileDoesNotExist($this->out.'/sitemap.xml');
        self::assertFileExists($this->out.'/_worker.js', 'The recette must be protected by a password.');
    }
}
