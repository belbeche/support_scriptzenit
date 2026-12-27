<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Pour l'équipe seulement : une note ne quitte jamais cette application. */
#[ORM\Entity]
class Note
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    public readonly \DateTimeImmutable $le;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'notes')] #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')] public readonly Dossier $dossier,
        #[ORM\Column(length: 120)] public readonly string $agent,
        #[ORM\Column(type: Types::TEXT)] public readonly string $contenu,
    ) {
        $this->le = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
