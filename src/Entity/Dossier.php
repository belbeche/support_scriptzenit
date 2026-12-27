<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DossierRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * La copie de travail d'une demande faite sur axishumain.fr.
 *
 * L'original reste là-bas : ici on lit, on note, on prépare la réponse. Une
 * demande effacée sur axishumain.fr s'efface ici avec tout ce qui la suit.
 */
#[ORM\Entity(repositoryClass: DossierRepository::class)]
#[ORM\UniqueConstraint(fields: ['source', 'ref'])]
#[ORM\Index(fields: ['etat', 'dernierLe'])]
#[ORM\Index(fields: ['clientCourriel'])]
#[ORM\Index(fields: ['clientRef'])]
class Dossier
{
    public const A_TRAITER = 'a_traiter';
    public const ATTENTE = 'attente_client';
    public const RESOLU = 'resolu';
    public const ETATS = [self::A_TRAITER => 'À traiter', self::ATTENTE => 'Chez le client', self::RESOLU => 'Terminés'];
    public const SOURCES = ['aide' => 'Site en ligne', 'ticket' => 'Devis et projets'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    public string $objet = '';

    #[ORM\Column(length: 200, nullable: true)]
    public ?string $projet = null;

    #[ORM\Column(length: 20)]
    public string $etat = self::A_TRAITER;

    #[ORM\Column(length: 40)]
    public string $priorite = 'moyenne';

    #[ORM\Column(length: 200)]
    public string $clientNom = '';

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $clientCourriel = null;

    /** Le compte du client sur axishumain.fr. C'est lui, et pas l'e-mail, qui dit à qui est la demande. */
    #[ORM\Column(length: 36, nullable: true)]
    public ?string $clientRef = null;

    #[ORM\Column]
    public \DateTimeImmutable $creeLe;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $echeance = null;

    #[ORM\Column]
    public \DateTimeImmutable $dernierLe;

    /** @var Collection<int, Message> */
    #[ORM\OneToMany(mappedBy: 'dossier', targetEntity: Message::class, cascade: ['persist', 'remove'], orphanRemoval: true, indexBy: 'ref')]
    #[ORM\OrderBy(['rang' => 'ASC'])]
    public Collection $messages;

    /** @var Collection<int, Note> */
    #[ORM\OneToMany(mappedBy: 'dossier', targetEntity: Note::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    public Collection $notes;

    /** @var Collection<int, Envoi> */
    #[ORM\OneToMany(mappedBy: 'dossier', targetEntity: Envoi::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    public Collection $envois;

    public function __construct(
        #[ORM\Column(length: 12)] public readonly string $source,
        #[ORM\Column(length: 36, options: ['fixed' => true])] public readonly string $ref,
    ) {
        $this->creeLe = $this->dernierLe = new \DateTimeImmutable();
        $this->messages = new ArrayCollection();
        $this->notes = new ArrayCollection();
        $this->envois = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function urgent(): bool
    {
        return self::A_TRAITER === $this->etat && (\in_array($this->priorite, ['urgente', 'haute', 'elevee', 'élevée', 'urgent'], true) || $this->enRetard());
    }

    public function enRetard(): bool
    {
        // L'échéance vaut pour la première réponse, pas pour toute la conversation.
        return self::A_TRAITER === $this->etat && null !== $this->echeance && $this->echeance < new \DateTimeImmutable() && !$this->dejaRepondu();
    }

    /** L'état, dit au client. */
    public function etatClient(): string
    {
        return match (true) {
            self::RESOLU === $this->etat => 'Terminée',
            self::ATTENTE === $this->etat => 'Nous avons répondu',
            $this->dejaRepondu() => 'Nous lisons votre message',
            default => 'Reçue, réponse à venir',
        };
    }

    public function dejaRepondu(): bool
    {
        return $this->messages->exists(static fn ($k, Message $m) => 'support' === $m->auteur);
    }
}
