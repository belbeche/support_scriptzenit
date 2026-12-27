<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Une personne qui répond aux clients. Son compte se crée en ligne de commande, jamais sur le site. */
#[ORM\Entity]
class Agent implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private string $motDePasse = '';

    public function __construct(
        #[ORM\Column(length: 180, unique: true)] private string $courriel,
        #[ORM\Column(length: 120)] private string $nom,
    ) {
        $this->courriel = mb_strtolower(trim($courriel));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getCourriel(): string
    {
        return $this->courriel;
    }

    public function getUserIdentifier(): string
    {
        return $this->courriel ?: throw new \LogicException('Agent sans courriel.');
    }

    public function getRoles(): array
    {
        return ['ROLE_AGENT'];
    }

    public function getPassword(): string
    {
        return $this->motDePasse;
    }

    public function setMotDePasse(string $hache): void
    {
        $this->motDePasse = $hache;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }
}
