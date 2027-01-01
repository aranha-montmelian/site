<?php

declare(strict_types=1);

namespace App\Twig;

use App\Build\CmsSettings;
use App\Content\ContentRepository;
use App\Content\ContentSchema;
use App\Instagram\FeedPost;
use App\Instagram\InstagramFeedStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

final readonly class SiteExtension
{
    private const array AUDIENCES = ['kids' => 'Kids / ado', 'adultes' => 'Adultes', 'tous' => 'Tous publics'];

    public function __construct(
        private ContentRepository $content,
        private InstagramFeedStore $instagram,
        private bool $classementsEnabled,
        #[Autowire(env: 'SITE_URL')] private string $siteUrl,
        #[Autowire(env: 'CF_ANALYTICS_TOKEN')] private string $analyticsToken,
        private CmsSettings $cms,
        #[Autowire(env: 'bool:SITE_INDEXABLE')] private bool $indexable,
        #[Autowire('%kernel.environment%')] private string $environment,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AsTwigFunction('content')]
    public function content(string $name): array
    {
        return $this->content->get($name);
    }

    /**
     * Slots grouped by day in week order, each day sorted by start time, with its place resolved.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    #[AsTwigFunction('planning_by_day')]
    public function planningByDay(): array
    {
        $places = [];
        foreach ($this->places() as $place) {
            $places[self::string($place['id'] ?? '')] = $place;
        }

        $days = array_fill_keys(ContentSchema::DAYS, []);
        foreach ($this->list($this->content->get('planning')['creneaux'] ?? []) as $slot) {
            $slot['lieu'] = $places[self::string($slot['lieu'] ?? '')] ?? null;
            $slot['public_libelle'] = self::AUDIENCES[self::string($slot['public'] ?? '')] ?? '';
            $days[self::string($slot['jour'] ?? '')][] = $slot;
        }
        foreach ($days as &$slots) {
            usort($slots, static fn (array $a, array $b): int => [$a['debut'] ?? '', $a['fin'] ?? ''] <=> [$b['debut'] ?? '', $b['fin'] ?? '']);
        }
        unset($slots);

        return array_filter($days);
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[AsTwigFunction('places')]
    public function places(): array
    {
        $places = [];
        foreach ($this->list($this->content->get('lieux')['lieux'] ?? []) as $index => $place) {
            $places[] = $place + ['couleur' => \sprintf('var(--lieu-%d)', $index % 4 + 1)];
        }

        return $places;
    }

    /**
     * @return list<FeedPost>
     */
    #[AsTwigFunction('instagram_posts')]
    public function instagramPosts(): array
    {
        return $this->instagram->load()->posts;
    }

    /**
     * Google Forms only renders inside a page with ?embedded=true; any other form provider gets a plain link.
     */
    #[AsTwigFunction('form_embed_url')]
    public function formEmbedUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if (!\is_array($parts) || 'docs.google.com' !== ($parts['host'] ?? null) || !str_contains($parts['path'] ?? '', '/forms/')) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);
        $query['embedded'] = 'true';

        return \sprintf('https://docs.google.com%s?%s', $parts['path'], http_build_query($query));
    }

    #[AsTwigFunction('classements_enabled')]
    public function classementsEnabled(): bool
    {
        return $this->classementsEnabled;
    }

    #[AsTwigFunction('site_url')]
    public function siteUrl(string $path = '/'): string
    {
        return rtrim($this->siteUrl, '/').$path;
    }

    /**
     * In development, bin/dev-router.php serves /admin in local mode, so the link is always shown there.
     */
    #[AsTwigFunction('admin_published')]
    public function adminPublished(): bool
    {
        return 'dev' === $this->environment || $this->cms->isComplete();
    }

    #[AsTwigFunction('site_indexable')]
    public function siteIndexable(): bool
    {
        return $this->indexable;
    }

    #[AsTwigFunction('analytics_token')]
    public function analyticsToken(): string
    {
        return $this->analyticsToken;
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(mixed $value): array
    {
        $list = [];
        foreach (\is_array($value) ? $value : [] as $item) {
            if (\is_array($item)) {
                $list[] = array_filter($item, static fn (int|string $key): bool => \is_string($key), \ARRAY_FILTER_USE_KEY);
            }
        }

        return $list;
    }
}
