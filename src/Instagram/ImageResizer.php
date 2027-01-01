<?php

declare(strict_types=1);

namespace App\Instagram;

use App\Sync\SyncFailed;

final readonly class ImageResizer
{
    /** Decoding is refused above this, so a tiny file cannot expand into gigabytes of memory. */
    private const int MAX_PIXELS = 40_000_000;

    /**
     * @param positive-int $size
     */
    public function __construct(private int $size = 640, private int $quality = 82)
    {
    }

    /**
     * Crops the centre into a square, so the grid stays regular whatever the post's ratio.
     */
    public function toSquareJpeg(string $imageData, string $targetPath): void
    {
        $size = @getimagesizefromstring($imageData);
        if (false === $size) {
            throw new SyncFailed('Une image Instagram est illisible.');
        }
        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new SyncFailed('Une image Instagram est anormalement grande.');
        }

        $source = @imagecreatefromstring($imageData);
        if (false === $source) {
            throw new SyncFailed('Une image Instagram est illisible.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $target = imagecreatetruecolor($this->size, $this->size);
        if (false === $target) {
            throw new SyncFailed('Une image Instagram n\'a pas pu être redimensionnée.');
        }

        imagecopyresampled($target, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), $this->size, $this->size, $side, $side);
        if (!imagejpeg($target, $targetPath, $this->quality)) {
            throw new SyncFailed('Une image Instagram n\'a pas pu être enregistrée.');
        }
    }
}
