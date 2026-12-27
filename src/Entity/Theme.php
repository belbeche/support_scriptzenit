<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[UniqueEntity('slug', message: 'Un autre thème porte déjà cette adresse.')]
class Theme
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank, Assert\Length(max: 120)]
    public string $titre = '';

    #[ORM\Column(length: 120, unique: true)]
    #[Assert\NotBlank, Assert\Regex('/^[a-z0-9]+(-[a-z0-9]+)*$/', message: 'Des lettres minuscules, des chiffres et des tirets seulement.')]
    public string $slug = '';

    #[ORM\Column]
    public int $rang = 0;

    /** @var Collection<int, Guide> */
    #[ORM\OneToMany(mappedBy: 'theme', targetEntity: Guide::class)]
    #[ORM\OrderBy(['rang' => 'ASC', 'titre' => 'ASC'])]
    private Collection $guides;

    public function __construct()
    {
        $this->guides = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return Collection<int, Guide> */
    public function getGuides(): Collection
    {
        return $this->guides;
    }

    /** @return list<Guide> */
    public function publies(): array
    {
        return array_values($this->guides->filter(static fn (Guide $g) => $g->publie)->toArray());
    }
}
