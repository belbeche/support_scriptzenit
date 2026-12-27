<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Une seule ligne : où en est la lecture d'axishumain.fr. */
#[ORM\Entity]
class Suivi
{
    #[ORM\Id, ORM\Column]
    private int $id = 1;

    #[ORM\Column]
    public int $curseur = 0;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $luLe = null;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $completLe = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $erreur = null;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $erreurLe = null;

    /** Au-delà d'un quart d'heure sans lecture, la liste affichée n'est plus sûre. */
    public function aJour(): bool
    {
        return null === $this->erreur && null !== $this->luLe && $this->luLe > new \DateTimeImmutable('-15 minutes');
    }
}
