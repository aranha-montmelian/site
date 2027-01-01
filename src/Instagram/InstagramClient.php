<?php

declare(strict_types=1);

namespace App\Instagram;

use App\Sync\SyncFailed;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Unversioned endpoints on purpose: Meta then serves the oldest supported version, so the site keeps
 * working without anyone bumping a version number every two years.
 */
final readonly class InstagramClient
{
    private const string BASE_URL = 'https://graph.instagram.com';
    private const string FIELDS = 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp';

    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    /**
     * @return list<InstagramPost>
     */
    public function fetchRecentPosts(#[\SensitiveParameter] string $token, int $limit): array
    {
        $data = $this->get('/me/media', ['fields' => self::FIELDS, 'limit' => $limit, 'access_token' => $token]);
        $items = $data['data'] ?? null;
        if (!\is_array($items)) {
            throw new SyncFailed('Réponse Instagram inattendue : liste des publications absente.');
        }

        $posts = [];
        foreach ($items as $item) {
            if (\is_array($item) && null !== $post = $this->toPost($item)) {
                $posts[] = $post;
            }
        }

        return \array_slice($posts, 0, $limit);
    }

    public function refreshToken(#[\SensitiveParameter] string $token): RefreshedToken
    {
        $data = $this->get('/refresh_access_token', ['grant_type' => 'ig_refresh_token', 'access_token' => $token]);
        $value = $data['access_token'] ?? null;
        $expiresIn = $data['expires_in'] ?? null;
        if (!\is_string($value) || '' === $value || !\is_int($expiresIn)) {
            throw new SyncFailed('Réponse Instagram inattendue lors du renouvellement de la clé.');
        }

        return new RefreshedToken($value, $expiresIn);
    }

    /**
     * @param array<string, string|int> $query
     *
     * @return array<mixed>
     */
    private function get(string $path, array $query): array
    {
        try {
            $response = $this->httpClient->request('GET', self::BASE_URL.$path, ['query' => $query]);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (ExceptionInterface|\JsonException) {
            // The underlying exception is dropped on purpose: its message contains the URL, hence the token.
            throw new SyncFailed('Instagram est injoignable ou a répondu de façon illisible.');
        }

        if ($status >= 400) {
            throw new SyncFailed($this->describeError($status, $data));
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     */
    private function describeError(int $status, array $data): string
    {
        $error = $data['error'] ?? null;
        $code = \is_array($error) && \is_int($error['code'] ?? null) ? $error['code'] : null;

        if (190 === $code || 401 === $status) {
            return 'La clé Instagram est invalide ou expirée : il faut refaire l\'autorisation Instagram (voir NOTICE-CLUB.md).';
        }
        if (\in_array($code, [4, 17, 32, 613], true) || 429 === $status) {
            return 'Instagram limite temporairement les requêtes : la synchronisation reprendra seule.';
        }

        return \sprintf('Instagram a refusé la requête (HTTP %d%s).', $status, null !== $code ? ', code '.$code : '');
    }

    /**
     * @param array<mixed> $item
     */
    private function toPost(array $item): ?InstagramPost
    {
        $id = $item['id'] ?? null;
        $permalink = $item['permalink'] ?? null;
        $timestamp = $item['timestamp'] ?? null;
        $type = $item['media_type'] ?? null;
        if (!\is_string($id) || !\is_string($permalink) || !\is_string($timestamp)) {
            return null;
        }

        $isVideo = 'VIDEO' === $type;
        $candidates = $isVideo ? [$item['thumbnail_url'] ?? null, $item['media_url'] ?? null] : [$item['media_url'] ?? null, $item['thumbnail_url'] ?? null];
        $imageUrl = null;
        foreach ($candidates as $candidate) {
            if (\is_string($candidate) && str_starts_with($candidate, 'https://')) {
                $imageUrl = $candidate;
                break;
            }
        }
        if (null === $imageUrl || !str_starts_with($permalink, 'https://www.instagram.com/')) {
            return null;
        }

        try {
            $publishedAt = new \DateTimeImmutable($timestamp);
        } catch (\Exception) {
            return null;
        }

        $caption = $item['caption'] ?? '';

        return new InstagramPost($id, $permalink, $imageUrl, $isVideo, \is_string($caption) ? $caption : '', $publishedAt);
    }
}
