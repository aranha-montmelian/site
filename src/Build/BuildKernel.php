<?php

declare(strict_types=1);

namespace App\Build;

use App\Kernel;

/**
 * Production kernel used by app:build. Its own class and cache folder keep it apart from the kernel running the
 * command, even when both run in the prod environment.
 */
final class BuildKernel extends Kernel
{
    public function __construct()
    {
        parent::__construct('prod', false);
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir().'/var/cache/build';
    }

    public function getBuildDir(): string
    {
        return $this->getCacheDir();
    }
}
