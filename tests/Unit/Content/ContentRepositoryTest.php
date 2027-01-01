<?php

declare(strict_types=1);

namespace App\Tests\Unit\Content;

use App\Content\ContentRepository;
use App\Content\InvalidContent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Yaml\Yaml;

final class ContentRepositoryTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/aranha-content-'.bin2hex(random_bytes(4));
        $fs = new Filesystem();
        $fs->mirror(\dirname(__DIR__, 3).'/tests/fixtures/content', $this->dir.'/content', options: ['override' => true]);
        $fs->dumpFile($this->dir.'/content/media/accueil.jpg', 'jpeg');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testShippedContentIsValid(): void
    {
        $content = $this->repository()->all();

        self::assertSame('Saison 2026-2027', $content['planning']['saison']);
        self::assertArrayNotHasKey('association', $content['mentions']);
    }

    public function testUnknownPlaceIsReportedWithFileAndField(): void
    {
        $this->set('planning', ['creneaux', 1, 'lieu'], 'gymnase');

        $this->assertErrorContains('content/planning.yaml : creneaux[1].lieu : lieu « gymnase » inconnu');
    }

    public function testNegativePriceIsReported(): void
    {
        $this->set('tarifs', ['tarifs', 0, 'prix'], -5);

        $this->assertErrorContains('content/tarifs.yaml : tarifs[0].prix');
    }

    public function testNonHttpsRegistrationLinkIsReported(): void
    {
        $this->set('inscription', ['adulte', 'lien_formulaire'], 'http://forms.example.com/x');

        $this->assertErrorContains('content/inscription.yaml : adulte.lien_formulaire : Adresse web invalide');
    }

    public function testEndBeforeStartIsReported(): void
    {
        $this->set('planning', ['creneaux', 0, 'fin'], '17:00');

        $this->assertErrorContains('content/planning.yaml : creneaux[0].fin');
    }

    public function testActiveAnnouncementNeedsText(): void
    {
        $this->edit('annonce', static fn (): array => ['active' => true, 'texte' => '']);

        $this->assertErrorContains('content/annonce.yaml : texte');
    }

    public function testMissingCoachPhotoFileIsReported(): void
    {
        $this->set('coachs', ['coachs', 0, 'photo'], '/media/absente.jpg');

        $this->assertErrorContains('content/coachs.yaml : coachs[0].photo : l\'image « /media/absente.jpg » est introuvable');
    }

    public function testSvgImageIsRefused(): void
    {
        (new Filesystem())->dumpFile($this->dir.'/content/media/logo.svg', '<svg onload="alert(1)"/>');
        $this->set('accueil', ['image'], '/media/logo.svg');

        $this->assertErrorContains('content/accueil.yaml : image : « /media/logo.svg » n\'est pas une photo acceptée');
    }

    public function testEmptyEntryKeepsTheRealPositionOfTheNextOne(): void
    {
        $this->edit('coachs', static fn (): array => ['coachs' => [null, ['nom' => 'Chris', 'photo' => 'pas-une-image']]]);

        $this->assertErrorContains('content/coachs.yaml : coachs[1].photo');
    }

    public function testEmptyOptionalFieldsAreAccepted(): void
    {
        $this->edit('coachs', static fn (): array => ['coachs' => [['nom' => 'Chris', 'role' => '', 'photo' => '', 'presentation' => null, 'instagram' => '']]]);
        $this->set('contacts', ['facebook'], '');
        $this->edit('mentions', static fn (): array => ['association' => '', 'siege' => '', 'rna' => '', 'directeur_publication' => '']);

        $content = $this->repository()->all();

        self::assertSame([['nom' => 'Chris']], $content['coachs']['coachs']);
        self::assertArrayNotHasKey('facebook', $content['contacts']);
    }

    /**
     * @param callable(): array<mixed> $replacement
     */
    private function edit(string $name, callable $replacement): void
    {
        file_put_contents($this->dir.'/content/'.$name.'.yaml', Yaml::dump($replacement(), 6));
    }

    /**
     * @param non-empty-list<string|int> $path
     */
    private function set(string $name, array $path, mixed $value): void
    {
        $file = $this->dir.'/content/'.$name.'.yaml';
        $data = Yaml::parseFile($file);
        self::assertIsArray($data);
        file_put_contents($file, Yaml::dump(self::withValue($data, $path, $value), 6));
    }

    /**
     * @param array<mixed>               $data
     * @param non-empty-list<string|int> $path
     *
     * @return array<mixed>
     */
    private static function withValue(array $data, array $path, mixed $value): array
    {
        $key = array_shift($path);
        if ([] === $path) {
            $data[$key] = $value;

            return $data;
        }
        $child = $data[$key] ?? [];
        $data[$key] = self::withValue(\is_array($child) ? $child : [], $path, $value);

        return $data;
    }

    private function assertErrorContains(string $expected): void
    {
        try {
            $this->repository()->all();
            self::fail('Une erreur de contenu était attendue.');
        } catch (InvalidContent $e) {
            self::assertStringContainsString($expected, implode("\n", $e->errors));
        }
    }

    private function repository(): ContentRepository
    {
        return new ContentRepository($this->dir.'/content', Validation::createValidator());
    }
}
