<?php

declare(strict_types=1);

namespace App\Command;

use App\Liaison\Synchro;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:liaison:synchroniser', 'Envoie les réponses en attente, puis relève les demandes d’axishumain.fr')]
final class SynchroniserCommand
{
    public function __construct(private readonly Synchro $synchro)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Relire toutes les demandes, pas seulement les nouvelles')] bool $complet = false): int
    {
        $this->synchro->envoyer();
        if (!$this->synchro->relever($complet)) {
            $io->error((string) $this->synchro->suivi()->erreur);

            return Command::FAILURE;
        }
        $io->success('Le support est à jour.');

        return Command::SUCCESS;
    }
}
