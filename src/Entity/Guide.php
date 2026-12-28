<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: \App\Repository\GuideRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity('slug', message: 'Un autre guide porte déjà cette adresse.')]
class Guide
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'guides')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Choisissez un thème.')]
    public ?Theme $theme = null;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank, Assert\Length(max: 160)]
    public string $titre = '';

    #[ORM\Column(length: 160, unique: true)]
    #[Assert\NotBlank, Assert\Regex('/^[a-z0-9]+(-[a-z0-9]+)*$/', message: 'Des lettres minuscules, des chiffres et des tirets seulement.')]
    public string $slug = '';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank, Assert\Length(max: 255)]
    public string $resume = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank, Assert\Length(max: 60000)]
    public string $contenu = '';

    #[ORM\Column]
    public bool $publie = false;

    #[ORM\Column]
    public int $rang = 0;

    /** Ce que l'import a posé la dernière fois. Différent d'empreinte() : le guide a été repris dans la console. */
    #[ORM\Column(length: 40, nullable: true)]
    public ?string $importe = null;

    #[ORM\Column]
    private \DateTimeImmutable $majLe;

    public function __construct()
    {
        $this->majLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Un formulaire renvoie des fins de ligne Windows : elles ne comptent pas comme un changement. */
    public function empreinte(): string
    {
        return sha1(implode("\n", [$this->titre, $this->resume, (string) $this->theme?->slug, trim(str_replace("\r\n", "\n", $this->contenu))]));
    }

    public function getMajLe(): \DateTimeImmutable
    {
        return $this->majLe;
    }

    #[ORM\PreUpdate]
    public function dater(): void
    {
        $this->majLe = new \DateTimeImmutable();
    }
}
