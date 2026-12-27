<?php

declare(strict_types=1);

namespace App\Client;

use Symfony\Component\Security\Core\User\UserInterface;

/** Un client reconnu par axishumain.fr. Rien n'est gardé en base : il vit le temps de sa session. */
final readonly class Client implements UserInterface
{
    public function __construct(public string $ref, public string $nom, public string $courriel)
    {
    }

    public function getRoles(): array
    {
        return ['ROLE_CLIENT'];
    }

    public function getUserIdentifier(): string
    {
        return $this->ref;
    }

    public function eraseCredentials(): void
    {
    }
}
