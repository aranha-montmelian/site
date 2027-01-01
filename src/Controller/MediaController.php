<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves content/media and data/instagram while developing; app:build copies them next to the pages instead.
 */
final readonly class MediaController
{
    public function __construct(
        private string $contentDir,
        private string $dataDir,
    ) {
    }

    #[Route('/{folder}/{file}', name: 'media', requirements: ['folder' => 'media|instagram', 'file' => '[A-Za-z0-9_.-]+\.(jpe?g|png|webp)'])]
    public function __invoke(string $folder, string $file): BinaryFileResponse
    {
        $path = ('media' === $folder ? $this->contentDir.'/media' : $this->dataDir.'/instagram').'/'.basename($file);
        if (!is_file($path)) {
            throw new NotFoundHttpException();
        }

        return new BinaryFileResponse($path);
    }
}
