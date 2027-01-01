<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

final class BuildCommandTest extends KernelTestCase
{
    private static string $out;

    public static function setUpBeforeClass(): void
    {
        self::$out = sys_get_temp_dir().'/aranha-build-'.bin2hex(random_bytes(4));
        $application = new Application(self::bootKernel());
        $tester = new CommandTester($application->find('app:build'));
        $tester->execute(['--output' => self::$out]);
        $tester->assertCommandIsSuccessful($tester->getDisplay());
        self::ensureKernelShutdown();
    }

    public static function tearDownAfterClass(): void
    {
        (new Filesystem())->remove(self::$out);
    }

    public function testEveryPageAndTechnicalFileIsGenerated(): void
    {
        foreach (['index.html', 'planning.html', 'tarifs.html', 'club.html', 'mentions-legales.html', '404.html', 'sitemap.xml', 'robots.txt', '_headers', 'favicon.svg', 'media/accueil.jpg'] as $file) {
            self::assertFileExists(self::$out.'/'.$file);
        }
        self::assertFileDoesNotExist(self::$out.'/competitions.html');
        self::assertFileDoesNotExist(self::$out.'/index.php');
        self::assertFileDoesNotExist(self::$out.'/_worker.js', 'Production must not ask for the recette password.');
        self::assertStringContainsString('Page introuvable', (string) file_get_contents(self::$out.'/404.html'));
        self::assertStringNotContainsString('noindex', (string) file_get_contents(self::$out.'/index.html'));
        self::assertStringStartsNotWith("/*\n  X-Robots-Tag", (string) file_get_contents(self::$out.'/_headers'));
    }

    public function testNoInternalLinkIsBroken(): void
    {
        $broken = [];
        foreach ((new Finder())->files()->in(self::$out)->name('*.html') as $file) {
            $crawler = new Crawler((string) file_get_contents($file->getPathname()));
            foreach ($crawler->filter('[href], [src]') as $node) {
                \assert($node instanceof \DOMElement);
                $target = $node->getAttribute('href') ?: $node->getAttribute('src');
                if (!str_starts_with($target, '/') || str_starts_with($target, '//')) {
                    continue;
                }
                if (!self::resolves((string) parse_url($target, \PHP_URL_PATH))) {
                    $broken[] = $file->getRelativePathname().' → '.$target;
                }
            }
            foreach ($crawler->filter('[style*="url("]') as $node) {
                \assert($node instanceof \DOMElement);
                if (1 === preg_match("/url\\('([^']+)'\\)/", $node->getAttribute('style'), $match) && !self::resolves($match[1])) {
                    $broken[] = $file->getRelativePathname().' → '.$match[1];
                }
            }
        }

        self::assertSame([], $broken);
    }

    public function testAdminIsPublishedWithItsSettingsInjected(): void
    {
        $config = (string) file_get_contents(self::$out.'/admin/config.yml');

        self::assertFileExists(self::$out.'/admin/index.html');
        self::assertStringContainsString('repo: aranha-montmelian/site', $config);
        self::assertStringContainsString('base_url: https://aranha-cms.example.workers.dev', $config);
        self::assertStringNotContainsString('__CMS_', $config);
    }

    public function testCompiledAssetsDoNotStayInPublic(): void
    {
        self::assertDirectoryDoesNotExist(\dirname(__DIR__, 2).'/public/assets');
        self::assertNotEmpty(glob(self::$out.'/assets/styles/app-*.css'));
    }

    public function testUploadedImagesCanNeverRunScripts(): void
    {
        $headers = (string) file_get_contents(self::$out.'/_headers');

        self::assertMatchesRegularExpression("#/media/\\*\n(  .*\n)*  Content-Security-Policy: default-src 'none'; sandbox#", $headers);
        self::assertStringContainsString('X-Frame-Options: DENY', $headers);
        self::assertStringContainsString('integrity="sha384-', (string) file_get_contents(self::$out.'/admin/index.html'));
    }

    private static function resolves(string $path): bool
    {
        if (str_ends_with($path, '/')) {
            return is_file(self::$out.$path.'index.html');
        }

        return is_file(self::$out.$path) || is_file(self::$out.$path.'.html');
    }
}
