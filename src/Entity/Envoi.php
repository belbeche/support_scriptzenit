<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Ce qui doit partir vers axishumain.fr : une réponse, ou un changement d'état.
 *
 * On l'écrit ici avant de l'envoyer. Si axishumain.fr est injoignable, rien
 * n'est perdu : l'envoi est refait plus tard, avec la même clé, et ne peut
 * donc pas arriver en double chez le client.
 */
#[ORM\Entity]
class Envoi
{
    public const REPONSE = 'reponse';
    public const ETAT = 'etat';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 36, unique: true, options: ['fixed' => true])]
    public readonly string $cle;

    #[ORM\Column]
    public readonly \DateTimeImmutable $creeLe;

    #[ORM\Column]
    public int $essais = 0;

    #[ORM\Column]
    public \DateTimeImmutable $prochainLe;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $erreur = null;

    /** Refusé pour de bon : seule une personne peut le relancer ou l'abandonner. */
    #[ORM\Column]
    public bool $bloque = false;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'envois')] #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')] public readonly Dossier $dossier,
        #[ORM\Column(length: 12)] public readonly string $type,
        #[ORM\Column(type: Types::TEXT)] public readonly string $contenu,
        #[ORM\Column(length: 120)] public readonly string $agent,
    ) {
        $this->cle = (string) Uuid::v7();
        $this->creeLe = $this->prochainLe = new \DateTimeImmutable();
        $dossier->envois->add($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function echoue(string $erreur, bool $definitif): void
    {
        ++$this->essais;
        $this->erreur = mb_substr($erreur, 0, 255);
        $this->bloque = $definitif;
        $this->prochainLe = new \DateTimeImmutable('+'.min(60, 2 ** min(6, $this->essais)).' minutes');
    }

    public function relancer(): void
    {
        $this->bloque = false;
        $this->prochainLe = new \DateTimeImmutable();
    }
}
