<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Guide;
use App\Entity\Theme;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Met en ligne les rubriques et les guides de contenu/. On peut la relancer autant de fois qu'on veut :
 * elle ajoute ce qui manque, met à jour ce qui a changé dans contenu/, et laisse ce qui a été repris dans la console.
 */
#[AsCommand('app:aide:importer', 'Importe les rubriques et les guides du dossier contenu/', aliases: ['app:guides:installer'])]
final class ImporterAideCommand
{
    /** @var array{ajout: list<string>, maj: list<string>, garde: list<string>} */
    private array $bilan;

    public function __construct(private readonly EntityManagerInterface $em, #[Autowire('%kernel.project_dir%/contenu')] private readonly string $dossier)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Montre ce qui changerait, sans rien enregistrer')] bool $essai = false,
        #[Option('Remplace aussi ce qui a été modifié dans la console')] bool $forcer = false,
    ): int {
        $this->bilan = ['ajout' => [], 'maj' => [], 'garde' => []];
        $themes = $rubriques = [];
        foreach ($this->em->getRepository(Theme::class)->findAll() as $t) {
            $themes[$t->slug] = $t;
        }
        foreach (Yaml::parseFile($this->dossier.'/themes.yaml') as $rang => $x) {
            $rubriques[$x['slug']] = $themes[$x['slug']] = $this->poser($themes[$x['slug']] ?? new Theme(), $x['slug'], [
                'titre' => $x['titre'], 'resume' => $x['resume'] ?? '', 'lien' => $x['lien'] ?? null, 'produit' => $x['produit'] ?? false, 'rang' => $rang,
            ], 'Rubrique « '.$x['titre'].' »', $forcer);
        }

        $guides = [];
        foreach ($this->em->getRepository(Guide::class)->findAll() as $g) {
            $guides[$g->slug] = $g;
        }
        foreach (glob($this->dossier.'/guides/*.md') ?: [] as $fichier) {
            [, $entete, $texte] = explode("---\n", str_replace("\r\n", "\n", (string) file_get_contents($fichier)), 3);
            $x = Yaml::parse($entete);
            $slug = (string) preg_replace('/^\d+-/', '', basename($fichier, '.md'));
            $theme = $rubriques[$x['theme']] ?? throw new \RuntimeException(basename($fichier).' : la rubrique « '.$x['theme'].' » n’existe pas dans themes.yaml.');
            $g = $guides[$slug] ?? new Guide();
            if (null === $g->getId()) {
                // La place et la visibilité se règlent ensuite dans la console.
                [$g->rang, $g->publie] = [(int) basename($fichier), true];
            }
            $this->poser($g, $slug, ['titre' => $x['titre'], 'resume' => $x['resume'], 'contenu' => trim($texte), 'theme' => $theme], $x['titre'], $forcer);
        }

        if (!$essai) {
            $this->em->flush();
        }
        foreach (['ajout' => 'Ajouté', 'maj' => 'Mis à jour', 'garde' => 'Modifié dans la console, laissé tel quel'] as $k => $nom) {
            if ($this->bilan[$k]) {
                $io->section($nom);
                $io->listing($this->bilan[$k]);
            }
        }
        $io->success(sprintf('%s%d ajoutés, %d mis à jour, %d laissés tels quels.', $essai ? 'Essai, rien n’est enregistré : ' : '', ...array_map('count', array_values($this->bilan))));

        return Command::SUCCESS;
    }

    /**
     * @template T of Theme|Guide
     *
     * @param T                    $o
     * @param array<string, mixed> $valeurs
     *
     * @return T
     */
    private function poser(Theme|Guide $o, string $slug, array $valeurs, string $nom, bool $forcer): Theme|Guide
    {
        $neuf = null === $o->getId();
        $avant = $o->empreinte();
        $vise = clone $o;
        foreach ($valeurs as $k => $v) {
            $vise->$k = $v;
        }
        $apres = $vise->empreinte();
        if (!$neuf && $avant === $apres) {
            $o->importe = $apres;

            return $o;
        }
        if (!$neuf && !$forcer && $o->importe !== $avant) {
            $this->bilan['garde'][] = $nom;

            return $o;
        }
        foreach ($valeurs as $k => $v) {
            $o->$k = $v;
        }
        [$o->slug, $o->importe] = [$slug, $apres];
        $this->em->persist($o);
        $this->bilan[$neuf ? 'ajout' : 'maj'][] = $nom;

        return $o;
    }
}
