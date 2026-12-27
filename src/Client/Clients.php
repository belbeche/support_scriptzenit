<?php

declare(strict_types=1);

namespace App\Client;

use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Les comptes sont chez axishumain.fr : ici on ne fait que relire la session.
 *
 * @implements UserProviderInterface<Client>
 */
final class Clients implements UserProviderInterface
{
    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        throw new UserNotFoundException();
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        return $user instanceof Client ? $user : throw new UnsupportedUserException();
    }

    public function supportsClass(string $class): bool
    {
        return Client::class === $class;
    }
}
