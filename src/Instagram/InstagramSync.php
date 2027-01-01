<?php

declare(strict_types=1);

namespace App\Instagram;

use App\Sync\SyncFailed;
use Psr\Clock\ClockInterface;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class InstagramSync
{
    public const string NAME = 'instagram';
    public const int POST_COUNT = 9;
    private const string REFRESH_EVERY = 'P7D';
    private const int MAX_IMAGE_BYTES = 15_000_000;
    /** Images are only downloaded from Instagram's own CDNs. */
    private const string IMAGE_HOSTS = '/(^|\.)(cdninstagram\.com|fbcdn\.net)$/';

    public function __construct(
        private InstagramClient $client,
        private InstagramFeedStore $store,
        private ImageResizer $resizer,
        private HttpClientInterface $httpClient,
        private ClockInterface $clock,
        private Filesystem $filesystem = new Filesystem(),
    ) {
    }

    /**
     * Nothing on disk changes unless every post and image was fetched: a failed run keeps the last good feed.
     * Every failure, network or disk, surfaces as SyncFailed so that it is recorded and alerted on.
     *
     * @param string|null $tokenOutputPath where to write a renewed token; without it, the token is never renewed
     */
    public function run(#[\SensitiveParameter] string $token, ?string $tokenOutputPath = null): InstagramSyncResult
    {
        if ('' === trim($token)) {
            throw new SyncFailed('Aucune clé Instagram n\'est configurée (variable INSTAGRAM_TOKEN vide).');
        }

        try {
            return $this->doRun($token, $tokenOutputPath);
        } catch (IOExceptionInterface) {
            throw new SyncFailed('Les fichiers Instagram du site n\'ont pas pu être écrits.');
        }
    }

    private function doRun(#[\SensitiveParameter] string $token, ?string $tokenOutputPath): InstagramSyncResult
    {
        $previous = $this->store->load();
        $posts = $this->client->fetchRecentPosts($token, self::POST_COUNT);
        if ([] === $posts) {
            throw new SyncFailed('Instagram n\'a renvoyé aucune publication exploitable.');
        }

        $feedPosts = $this->storeImagesAndFeed($posts, $previous->tokenRefreshedAt);

        $refreshed = false;
        if (null !== $tokenOutputPath && $this->isRefreshDue($previous->tokenRefreshedAt)) {
            $renewed = $this->client->refreshToken($token);
            $this->writeSecret($tokenOutputPath, $renewed->value);
            $this->store->save(new InstagramFeed($feedPosts, $this->clock->now()));
            $refreshed = true;
        }

        return new InstagramSyncResult(\count($feedPosts), $refreshed);
    }

    /**
     * The file is created unreadable by others from the start, never readable even for an instant.
     */
    private function writeSecret(string $path, #[\SensitiveParameter] string $value): void
    {
        $previousUmask = umask(0077);
        try {
            $this->filesystem->dumpFile($path, $value);
            $this->filesystem->chmod($path, 0600);
        } finally {
            umask($previousUmask);
        }
    }

    private function isRefreshDue(?\DateTimeImmutable $lastRefresh): bool
    {
        return null === $lastRefresh || $lastRefresh->add(new \DateInterval(self::REFRESH_EVERY)) <= $this->clock->now();
    }

    /**
     * New images are prepared aside, then swapped with the current ones; the current ones are only deleted once the
     * feed pointing to the new images is saved, and come back if anything fails before that.
     *
     * @param list<InstagramPost> $posts
     *
     * @return list<FeedPost>
     */
    private function storeImagesAndFeed(array $posts, ?\DateTimeImmutable $tokenRefreshedAt): array
    {
        $imagesDir = $this->store->imagesDir();
        $staging = $imagesDir.'.staging';
        $old = $imagesDir.'.old';
        $this->filesystem->remove([$staging, $old]);
        $this->filesystem->mkdir($staging);

        try {
            $feedPosts = [];
            foreach ($posts as $post) {
                $fileName = preg_replace('/[^A-Za-z0-9_-]/', '', $post->id).'.jpg';
                $existing = $imagesDir.'/'.$fileName;
                if (is_file($existing)) {
                    $this->filesystem->copy($existing, $staging.'/'.$fileName);
                } else {
                    $this->resizer->toSquareJpeg($this->download($post->imageUrl), $staging.'/'.$fileName);
                }
                $feedPosts[] = new FeedPost($post->id, $post->permalink, $fileName, $post->isVideo, $post->caption, $post->publishedAt);
            }

            if (is_dir($imagesDir)) {
                $this->filesystem->rename($imagesDir, $old);
            }
            try {
                $this->filesystem->rename($staging, $imagesDir);
                $this->store->save(new InstagramFeed($feedPosts, $tokenRefreshedAt));
            } catch (\Throwable $e) {
                if (is_dir($old)) {
                    $this->filesystem->remove($imagesDir);
                    $this->filesystem->rename($old, $imagesDir);
                }
                throw $e;
            }
            $this->filesystem->remove($old);
        } finally {
            $this->filesystem->remove($staging);
        }

        return $feedPosts;
    }

    private function download(string $url): string
    {
        if (!self::isInstagramCdn($url)) {
            throw new SyncFailed('Une image Instagram vient d\'une adresse inattendue : elle n\'a pas été téléchargée.');
        }

        try {
            // Redirects are refused: they could lead outside Instagram's CDNs.
            $response = $this->httpClient->request('GET', $url, [
                'max_redirects' => 0,
                'on_progress' => static function (int $downloaded, int $size): void {
                    if ($downloaded > self::MAX_IMAGE_BYTES || $size > self::MAX_IMAGE_BYTES) {
                        throw new SyncFailed('Une image Instagram est anormalement lourde.');
                    }
                },
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new SyncFailed(\sprintf('Une image Instagram est indisponible (HTTP %d).', $response->getStatusCode()));
            }

            return $response->getContent();
        } catch (ExceptionInterface $e) {
            // The HTTP client wraps exceptions thrown from on_progress.
            $previous = $e->getPrevious();
            throw $previous instanceof SyncFailed ? $previous : new SyncFailed('Une image Instagram n\'a pas pu être téléchargée.');
        }
    }

    private static function isInstagramCdn(string $url): bool
    {
        $host = parse_url($url, \PHP_URL_HOST);

        return str_starts_with($url, 'https://') && \is_string($host) && 1 === preg_match(self::IMAGE_HOSTS, strtolower($host));
    }
}
