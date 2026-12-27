<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(fields: ['dossier', 'ref'])]
class Message
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 12)]
    public string $auteur = 'client';

    #[ORM\Column(length: 200)]
    public string $nom = '';

    #[ORM\Column(type: Types::TEXT)]
    public string $contenu = '';

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $le = null;

    #[ORM\Column]
    public int $rang = 0;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'messages')] #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')] public readonly Dossier $dossier,
        #[ORM\Column(length: 36)] public readonly string $ref,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
