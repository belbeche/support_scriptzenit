<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Agent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand('app:agent', 'Crée le compte d’un agent, change son mot de passe, ou le retire')]
final class AgentCommand
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly UserPasswordHasherInterface $hacheur)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Adresse e-mail de l’agent')] string $courriel,
        #[Argument('Le nom que verront les clients (à la création)')] string $nom = '',
        #[Option('Retirer ce compte')] bool $retirer = false,
    ): int {
        $courriel = mb_strtolower(trim($courriel));
        $agent = $this->em->getRepository(Agent::class)->findOneBy(['courriel' => $courriel]);
        if ($retirer) {
            if (null === $agent) {
                $io->error('Aucun compte à cette adresse.');

                return Command::FAILURE;
            }
            $this->em->remove($agent);
            $this->em->flush();
            $io->success('Compte retiré.');

            return Command::SUCCESS;
        }
        if (false === filter_var($courriel, \FILTER_VALIDATE_EMAIL) || (null === $agent && '' === trim($nom))) {
            $io->error('Il faut une adresse e-mail valide et, pour un nouveau compte, un nom.');

            return Command::INVALID;
        }
        // Tiré au sort et montré une seule fois : jamais tapé en clair dans l'historique du terminal.
        $motDePasse = rtrim(strtr(base64_encode(random_bytes(15)), '+/', '-_'), '=');
        $nouveau = null === $agent;
        $agent ??= new Agent($courriel, trim($nom));
        $agent->setMotDePasse($this->hacheur->hashPassword($agent, $motDePasse));
        $this->em->persist($agent);
        $this->em->flush();
        $io->success($nouveau ? 'Compte créé.' : 'Mot de passe changé.');
        $io->writeln('Mot de passe provisoire, à changer dans « Mon compte » : '.$motDePasse);

        return Command::SUCCESS;
    }
}
