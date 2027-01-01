<?php

declare(strict_types=1);

namespace App\Command;

use App\Build\BuildFailed;
use App\Build\BuildKernel;
use App\Build\CmsSettings;
use App\Content\ContentRepository;
use App\Content\InvalidContent;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpFoundation\Request;

/**
 * The site is written to a temporary folder and swapped in only once complete: a failed build leaves the previous one
 * untouched. Pages read the same environment variables as this command (CONTENT_DIR, DATA_DIR, SITE_URL...).
 */
#[AsCommand(name: 'app:build', description: 'Génère le site statique dans build/')]
final readonly class BuildCommand
{
    /** Route path => file written in build/. "/planning" becomes planning.html so Cloudflare Pages serves it without a redirect. */
    private const array PAGES = [
        '/' => 'index.html',
        '/planning' => 'planning.html',
        '/tarifs' => 'tarifs.html',
        '/club' => 'club.html',
        '/mentions-legales' => 'mentions-legales.html',
    ];

    /** Inside the project, the output may only go there: anything else could wipe source files. */
    private const array ALLOWED_OUTPUT_ROOTS = ['build', 'var'];

    private const string IMAGE_FILES = '/\.(jpe?g|png|webp)$/i';

    public function __construct(
        private ContentRepository $content,
        private string $projectDir,
        private string $contentDir,
        private string $dataDir,
        private bool $classementsEnabled,
        #[Autowire(env: 'SITE_URL')] private string $siteUrl,
        #[Autowire(env: 'bool:SITE_INDEXABLE')] private bool $indexable,
        private CmsSettings $cms,
        private Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Dossier de sortie')] string $output = 'build',
    ): int {
        try {
            $this->content->all();
        } catch (InvalidContent $e) {
            $io->error(['Contenus invalides, rien n\'a été généré :', ...$e->errors]);

            return Command::FAILURE;
        }

        try {
            $out = $this->outputDir($output);
            $this->checkSiteUrl();
            $pageCount = $this->build($out, $io);
        } catch (BuildFailed $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('%d pages générées dans %s.', $pageCount, $output));

        return Command::SUCCESS;
    }

    private function outputDir(string $output): string
    {
        $out = Path::canonicalize(Path::makeAbsolute('' === trim($output) ? 'build' : $output, $this->projectDir));
        $root = Path::canonicalize($this->projectDir);
        if (Path::isBasePath($out, $root)) {
            throw new BuildFailed(\sprintf('Dossier de sortie refusé : « %s » contient le projet.', $output));
        }
        if (Path::isBasePath($root, $out) && !\in_array(explode('/', Path::makeRelative($out, $root))[0], self::ALLOWED_OUTPUT_ROOTS, true)) {
            throw new BuildFailed(\sprintf('Dossier de sortie refusé : « %s ». Dans le projet, seuls build/ et var/ sont autorisés.', $output));
        }

        return $out;
    }

    private function checkSiteUrl(): void
    {
        $scheme = parse_url($this->siteUrl, \PHP_URL_SCHEME);
        if (false === filter_var($this->siteUrl, \FILTER_VALIDATE_URL) || !\in_array($scheme, ['http', 'https'], true)) {
            throw new BuildFailed(\sprintf('SITE_URL n\'est pas une adresse valide : « %s ».', $this->siteUrl));
        }
    }

    private function build(string $out, SymfonyStyle $io): int
    {
        $tmp = $out.'.tmp';
        $publicAssets = $this->projectDir.'/public/assets';
        $this->filesystem->remove($tmp);
        $this->filesystem->mkdir($tmp);

        // Pages are rendered by a production kernel, whatever environment runs this command, so the output never
        // contains debug tooling.
        $this->filesystem->remove($this->projectDir.'/var/cache/build');
        $kernel = new BuildKernel();
        $pages = self::PAGES + ($this->classementsEnabled ? ['/competitions' => 'competitions.html'] : []);
        $succeeded = false;
        try {
            $kernel->boot();
            $this->compileAssets($kernel, $tmp);

            foreach ($pages as $path => $file) {
                $this->filesystem->dumpFile($tmp.'/'.$file, $this->render($kernel, $path, 200));
            }
            $this->filesystem->dumpFile($tmp.'/404.html', $this->render($kernel, '/404', 404));

            $this->copyFiles($tmp);
            if (!$this->publishAdmin($tmp)) {
                $io->warning('/admin n\'est pas publié : les variables CMS_REPO et CMS_AUTH_URL doivent être renseignées (CMS_AUTH_URL en https://).');
            }
            if ($this->indexable) {
                $this->writeSitemap($tmp, array_keys($pages));
            } else {
                // Cloudflare Pages runs _worker.js in front of every request: it asks for the recette password.
                $this->filesystem->copy($this->projectDir.'/worker/recette/_worker.js', $tmp.'/_worker.js');
                $io->note('Site non indexable (SITE_INDEXABLE vide ou 0) : les moteurs de recherche ne le référenceront pas. Normal en recette, à corriger en production.');
            }
            $this->writeRobots($tmp);
            $this->writeHeaders($tmp);

            $this->filesystem->remove($out);
            $this->filesystem->rename($tmp, $out);
            $succeeded = true;
        } finally {
            $kernel->shutdown();
            // Left in public/, compiled assets would shadow the live ones while developing.
            $this->filesystem->remove($publicAssets);
            if (!$succeeded) {
                $this->filesystem->remove($tmp);
            }
        }

        return \count($pages);
    }

    private function render(BuildKernel $kernel, string $path, int $expectedStatus): string
    {
        $response = $kernel->handle(Request::create($path));
        if ($expectedStatus !== $response->getStatusCode()) {
            throw new BuildFailed(\sprintf('La page %s a répondu %d au lieu de %d.', $path, $response->getStatusCode(), $expectedStatus));
        }

        return (string) $response->getContent();
    }

    private function compileAssets(BuildKernel $kernel, string $out): void
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $buffer = new BufferedOutput();
        $code = $application->run(new ArrayInput(['command' => 'asset-map:compile']), $buffer);
        if (Command::SUCCESS !== $code) {
            throw new BuildFailed("La compilation des assets a échoué :\n".$buffer->fetch());
        }

        $this->filesystem->mirror($this->projectDir.'/public/assets', $out.'/assets');
    }

    private function copyFiles(string $out): void
    {
        foreach ((new Finder())->files()->in($this->projectDir.'/public')->notName('index.php')->depth(0) as $file) {
            $this->filesystem->copy($file->getPathname(), $out.'/'.$file->getFilename());
        }
        // SVG files are never copied: opened directly, a crafted one would run scripts on the site's origin.
        foreach (['media' => $this->contentDir.'/media', 'instagram' => $this->dataDir.'/instagram'] as $target => $source) {
            if (is_dir($source)) {
                foreach ((new Finder())->files()->in($source)->name(self::IMAGE_FILES) as $file) {
                    $this->filesystem->copy($file->getPathname(), $out.'/'.$target.'/'.$file->getRelativePathname());
                }
            }
        }
    }

    private function publishAdmin(string $out): bool
    {
        $config = $this->projectDir.'/admin/config.yml';
        if (!$this->cms->isComplete()) {
            return false;
        }
        if (!is_file($config)) {
            throw new BuildFailed('admin/config.yml est introuvable.');
        }

        $this->filesystem->mirror($this->projectDir.'/admin', $out.'/admin');
        $this->filesystem->dumpFile($out.'/admin/config.yml', strtr((string) file_get_contents($config), [
            '__CMS_REPO__' => $this->cms->repo,
            '__CMS_AUTH_URL__' => rtrim($this->cms->authUrl, '/'),
        ]));

        return true;
    }

    /**
     * @param list<string> $paths
     */
    private function writeSitemap(string $out, array $paths): void
    {
        $base = rtrim($this->siteUrl, '/');
        $urls = array_map(static fn (string $path): string => \sprintf('  <url><loc>%s</loc></url>', htmlspecialchars($base.$path, \ENT_XML1)), $paths);
        $this->filesystem->dumpFile($out.'/sitemap.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n".implode("\n", $urls)."\n</urlset>\n");
    }

    /**
     * A non-indexable site stays crawlable on purpose: search engines must read its noindex header to drop it.
     */
    private function writeRobots(string $out): void
    {
        $sitemap = $this->indexable ? "\nSitemap: ".rtrim($this->siteUrl, '/')."/sitemap.xml\n" : '';
        $this->filesystem->dumpFile($out.'/robots.txt', "User-agent: *\nDisallow: /admin/\n".$sitemap);
    }

    /**
     * frame-ancestors only works as a real header, not in the pages' <meta> policy. Uploaded images get a sandbox
     * policy so that, opened on their own, they can never run a script.
     */
    private function writeHeaders(string $out): void
    {
        $noindex = $this->indexable ? '' : "\n  X-Robots-Tag: noindex, nofollow";
        $this->filesystem->dumpFile($out.'/_headers', <<<HEADERS
            /*{$noindex}
              X-Content-Type-Options: nosniff
              X-Frame-Options: DENY
              Content-Security-Policy: frame-ancestors 'none'
              Referrer-Policy: strict-origin-when-cross-origin
              Permissions-Policy: camera=(), microphone=(), geolocation=(), interest-cohort=()
              Strict-Transport-Security: max-age=31536000

            /assets/*
              Cache-Control: public, max-age=31536000, immutable

            /media/*
              Cache-Control: public, max-age=3600
              Content-Security-Policy: default-src 'none'; sandbox

            /instagram/*
              Cache-Control: public, max-age=3600
              Content-Security-Policy: default-src 'none'; sandbox

            /admin/*
              X-Robots-Tag: noindex
              Cache-Control: no-store

            HEADERS);
    }
}
