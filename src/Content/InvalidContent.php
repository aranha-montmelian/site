<?php

declare(strict_types=1);

namespace App\Content;

final class InvalidContent extends \RuntimeException
{
    /**
     * @param list<string> $errors each one names the file and the field
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct("Contenus invalides :\n- ".implode("\n- ", $errors));
    }
}
