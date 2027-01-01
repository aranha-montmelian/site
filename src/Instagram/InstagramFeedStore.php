<?php

declare(strict_types=1);

namespace App\Instagram;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Reads and writes data/instagram.json, the only Instagram file the pages read.
 */
final readonly class InstagramFeedStore
{
    public function __construct(
        private string $dataDir,
        private Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function imagesDir(): string
    {
        return $this->dataDir.'/instagram';
    }

    /**
     * An unreadable file (a hand edit, a bad merge) reads as an empty feed: the pages simply hide the Instagram
     * section, and the next synchronisation rewrites the file.
     */
    public function load(): InstagramFeed
    {
        $path = $this->path();
        if (!is_file($path)) {
            return new InstagramFeed([], null);
        }

        try {
            return $this->parse((string) file_get_contents($path));
        } catch (\JsonException|\DateMalformedStringException) {
            return new InstagramFeed([], null);
        }
    }

    private function parse(string $json): InstagramFeed
    {
        $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($data)) {
            return new InstagramFeed([], null);
        }

        $posts = [];
        foreach (\is_array($data['posts'] ?? null) ? $data['posts'] : [] as $post) {
            if (\is_array($post) && \is_string($post['id'] ?? null) && \is_string($post['permalink'] ?? null) && \is_string($post['image'] ?? null)) {
                $posts[] = new FeedPost(
                    $post['id'],
                    $post['permalink'],
                    $post['image'],
                    true === ($post['isVideo'] ?? false),
                    \is_string($post['caption'] ?? null) ? $post['caption'] : '',
                    new \DateTimeImmutable(\is_string($post['publishedAt'] ?? null) ? $post['publishedAt'] : '@0'),
                );
            }
        }
        $refreshedAt = $data['tokenRefreshedAt'] ?? null;

        return new InstagramFeed($posts, \is_string($refreshedAt) ? new \DateTimeImmutable($refreshedAt) : null);
    }

    public function save(InstagramFeed $feed): void
    {
        $this->filesystem->dumpFile($this->path(), json_encode([
            'tokenRefreshedAt' => $feed->tokenRefreshedAt?->format(\DATE_ATOM),
            'posts' => array_map(static fn (FeedPost $post): array => [
                'id' => $post->id,
                'permalink' => $post->permalink,
                'image' => $post->image,
                'isVideo' => $post->isVideo,
                'caption' => $post->caption,
                'publishedAt' => $post->publishedAt->format(\DATE_ATOM),
            ], $feed->posts),
        ], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n");
    }

    private function path(): string
    {
        return $this->dataDir.'/instagram.json';
    }
}
