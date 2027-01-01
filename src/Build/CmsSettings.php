<?php

declare(strict_types=1);

namespace App\Build;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * /admin is only published when both settings are valid. The build and the footer link share this rule, so the
 * link never points to a page that does not exist.
 */
final readonly class CmsSettings
{
    public function __construct(
        #[Autowire(env: 'CMS_REPO')] public string $repo,
        #[Autowire(env: 'CMS_AUTH_URL')] public string $authUrl,
    ) {
    }

    public function isComplete(): bool
    {
        return 1 === preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $this->repo)
            && 1 === preg_match('#^https://[A-Za-z0-9.-]+(/[A-Za-z0-9._/-]*)?$#', $this->authUrl);
    }
}
