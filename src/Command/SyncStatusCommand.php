<?php

declare(strict_types=1);

namespace App\Command;

use App\Sync\SyncStateStore;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Exit code drives the alert in the deploy workflow: 0 working, 1 failing for less than 24 h, 2 failing longer,
 * 3 unknown synchronisation (never read as "working", so a typo cannot silence the alert).
 */
#[AsCommand(name: 'app:sync:status', description: 'Indique si une synchronisation est en panne, et depuis quand')]
final readonly class SyncStatusCommand
{
    public const int OK = 0;
    public const int FAILING = 1;
    public const int ALERT = 2;
    public const int UNKNOWN = 3;
    private const string ALERT_AFTER = 'PT24H';

    private const array HELP = [
        'instagram' => [
            'label' => 'La synchronisation Instagram',
            'steps' => [
                'Si le message parle d\'une clé invalide ou expirée : refaire l\'autorisation Instagram en suivant la section « Instagram ne se met plus à jour » de NOTICE-CLUB.md.',
                'Si Instagram limite les requêtes ou est injoignable : attendre, la synchronisation reprend seule.',
                'Sinon : ouvrir l\'onglet Actions du dépôt, puis la dernière exécution en échec, pour lire le détail.',
            ],
        ],
    ];

    public function __construct(
        private SyncStateStore $states,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument(description: 'Nom de la synchronisation, par exemple instagram')] string $name,
        #[Option(description: 'Écrit le texte complet du ticket d\'alerte en Markdown')] bool $markdown = false,
    ): int {
        if (!isset(self::HELP[$name])) {
            $output->writeln(\sprintf('<error>Synchronisation inconnue « %s ». Connues : %s.</error>', $name, implode(', ', array_keys(self::HELP))));

            return self::UNKNOWN;
        }

        $state = $this->states->get($name);
        $now = $this->clock->now();
        $label = self::HELP[$name]['label'];

        if (null === $state->failingSince) {
            $output->writeln($label.' fonctionne.');

            return self::OK;
        }

        $since = $state->failingSince->setTimezone(new \DateTimeZone('Europe/Paris'))->format('d/m/Y à H\hi');
        if (!$markdown) {
            $output->writeln(\sprintf('%s est en panne depuis le %s : %s', $label, $since, $state->lastError ?? 'cause inconnue'));
        } else {
            $output->writeln([
                \sprintf('%s est en panne depuis le **%s** (heure de Paris).', $label, $since),
                '',
                'Le site reste en ligne et affiche les dernières données récupérées.',
                '',
                '**Cause :** '.($state->lastError ?? 'inconnue'),
                '',
                '**Que faire :**',
                ...array_map(static fn (string $step): string => '- '.$step, self::HELP[$name]['steps']),
                '',
                'Ce ticket se fermera tout seul quand la synchronisation fonctionnera de nouveau.',
            ]);
        }

        return $state->isFailingLongerThan(new \DateInterval(self::ALERT_AFTER), $now) ? self::ALERT : self::FAILING;
    }
}
