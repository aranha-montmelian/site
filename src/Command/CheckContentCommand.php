<?php

declare(strict_types=1);

namespace App\Command;

use App\Content\ContentRepository;
use App\Content\InvalidContent;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:content:check', description: 'Vérifie les fichiers de contenu du site')]
final readonly class CheckContentCommand
{
    public function __construct(private ContentRepository $content)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $this->content->all();
        } catch (InvalidContent $e) {
            $io->error(['Contenus invalides :', ...$e->errors]);

            return Command::FAILURE;
        }

        $io->success('Contenus valides.');

        return Command::SUCCESS;
    }
}
