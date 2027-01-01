<?php

declare(strict_types=1);

namespace App\Command;

use App\Instagram\InstagramSync;
use App\Sync\SyncFailed;
use App\Sync\SyncStateStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:sync-instagram', description: 'Récupère les dernières publications Instagram du club')]
final readonly class SyncInstagramCommand
{
    public function __construct(
        private InstagramSync $sync,
        private SyncStateStore $states,
        #[Autowire(env: 'INSTAGRAM_TOKEN')] #[\SensitiveParameter] private string $token,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Fichier où écrire la clé renouvelée (sans cette option, la clé n\'est jamais renouvelée)')]
        ?string $tokenOutput = null,
    ): int {
        try {
            $result = $this->sync->run($this->token, $tokenOutput);
        } catch (SyncFailed $e) {
            $this->states->recordFailure(InstagramSync::NAME, $e->getMessage());
            $io->error($e->getMessage());

            return Command::FAILURE;
        } catch (\Throwable $e) {
            // Still recorded, so an unexpected bug raises the same alert as an Instagram outage.
            $this->states->recordFailure(InstagramSync::NAME, 'Erreur inattendue : le détail est dans l\'onglet Actions du dépôt.');
            throw $e;
        }

        $this->states->recordSuccess(InstagramSync::NAME);
        $io->success(\sprintf('%d publications synchronisées.%s', $result->postCount, $result->tokenRefreshed ? ' Clé Instagram renouvelée.' : ''));

        return Command::SUCCESS;
    }
}
