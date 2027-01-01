<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Pages are rendered from tests/fixtures/content, copied fresh into var/test before each test: what the club edits in
 * content/ never makes these tests fail, and a test interrupted halfway never leaves anything behind in the project.
 */
final class PagesTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $testDir;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $projectDir = \dirname(__DIR__, 2);
        $this->testDir = $projectDir.'/var/test';
        $fs = new Filesystem();
        $fs->remove([$this->testDir.'/content', $this->testDir.'/data']);
        $fs->mirror($projectDir.'/tests/fixtures/content', $this->testDir.'/content');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'accueil' => ['/', 'Jiu-jitsu brésilien à Montmélian depuis 2007'];
        yield 'planning' => ['/planning', 'Planning & lieux'];
        yield 'tarifs' => ['/tarifs', 'Tarifs & inscription'];
        yield 'club' => ['/club', 'Le club'];
        yield 'mentions' => ['/mentions-legales', 'Mentions légales'];
    }

    #[DataProvider('pages')]
    public function testPageRendersWithItsTitle(string $url, string $title): void
    {
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $title);
        self::assertSelectorExists('footer a[href="mailto:aranhamontmelian@gmail.com"]');
    }

    public function testCompetitionsPageIsHiddenUntilV2(): void
    {
        $this->client->request('GET', '/competitions');

        self::assertResponseStatusCodeSame(404);
    }

    public function testPlanningShowsEverySlotWithItsPlace(): void
    {
        $crawler = $this->client->request('GET', '/planning');

        self::assertCount(7, $crawler->filter('.slot'));
        self::assertSelectorTextContains('.day:first-child h3', 'lundi');
        self::assertSelectorTextContains('.day:first-child .slot__meta', 'Dojo de la place du Marché');
        self::assertSelectorTextContains('.day:last-child .slot__meta', 'Halle de gymnastique');
    }

    public function testRegistrationEmbedsTheGoogleFormWithAFallbackLink(): void
    {
        $crawler = $this->client->request('GET', '/tarifs');

        self::assertStringEndsWith('/viewform?embedded=true', (string) $crawler->filter('iframe.form-embed')->attr('src'));
        self::assertStringEndsWith('/viewform', (string) $crawler->filter('a.form-button')->attr('href'));
        self::assertStringEndsWith('/viewform', (string) $crawler->filter('.form-help a')->attr('href'));
        self::assertStringContainsString('frame-src https://docs.google.com https://accounts.google.com;', (string) $crawler->filter('meta[http-equiv="Content-Security-Policy"]')->attr('content'));
        self::assertSelectorTextContains('#inscription aside', 'Samuel Richard');
    }

    public function testAnnouncementBannerFollowsItsSwitch(): void
    {
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('.annonce');

        file_put_contents($this->contentFile('annonce'), "active: true\ntexte: Pas de cours pendant les vacances de Noël\n");
        $this->client->request('GET', '/');

        self::assertSelectorTextContains('.annonce', 'Pas de cours pendant les vacances de Noël');
    }

    public function testEmptyLegalFieldsAreFlaggedAsToComplete(): void
    {
        $crawler = $this->client->request('GET', '/mentions-legales');

        self::assertCount(4, $crawler->filter('.legal .todo'));
        self::assertSelectorTextContains('.legal', 'Cloudflare, Inc.');
    }

    public function testHomeWithoutInstagramDataHasNoInstagramSection(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.instagram');
    }

    public function testHomeShowsInstagramPostsWhenSynchronised(): void
    {
        (new Filesystem())->dumpFile($this->testDir.'/data/instagram.json', json_encode(['tokenRefreshedAt' => null, 'posts' => [
            ['id' => '1', 'permalink' => 'https://www.instagram.com/p/1/', 'image' => '1.jpg', 'isVideo' => true, 'caption' => 'Stage', 'publishedAt' => '2026-12-01T10:00:00+00:00'],
        ]], \JSON_THROW_ON_ERROR));

        $crawler = $this->client->request('GET', '/');

        self::assertSame('https://www.instagram.com/p/1/', $crawler->filter('.instagram a')->attr('href'));
        self::assertSame('/instagram/1.jpg', $crawler->filter('.instagram img')->attr('src'));
        self::assertSelectorExists('.instagram__video');
    }

    public function testAnalyticsTagOnlyWithAToken(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorNotExists('script[src*="cloudflareinsights"]');
    }

    private function contentFile(string $name): string
    {
        return $this->testDir.'/content/'.$name.'.yaml';
    }
}
