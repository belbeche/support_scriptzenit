<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Guide;
use App\Entity\Theme;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/** Pose les premiers guides. Un guide déjà en ligne n'est jamais réécrit : ce que vous avez corrigé reste. */
#[AsCommand('app:guides:installer', 'Ajoute les guides de départ qui manquent')]
final class GuidesCommand
{
    public function __construct(private readonly EntityManagerInterface $em, #[Autowire('%kernel.project_dir%/contenu')] private readonly string $dossier)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $themes = [];
        foreach (Yaml::parseFile($this->dossier.'/themes.yaml') as $rang => $x) {
            $t = $this->em->getRepository(Theme::class)->findOneBy(['slug' => $x['slug']]) ?? new Theme();
            if (null === $t->getId()) {
                [$t->slug, $t->titre, $t->rang] = [$x['slug'], $x['titre'], $rang];
                $this->em->persist($t);
            }
            $themes[$x['slug']] = $t;
        }
        $n = 0;
        foreach (glob($this->dossier.'/guides/*.md') ?: [] as $rang => $fichier) {
            [, $entete, $texte] = explode("---\n", str_replace("\r\n", "\n", (string) file_get_contents($fichier)), 3);
            $x = Yaml::parse($entete);
            $slug = (string) preg_replace('/^\d+-/', '', basename($fichier, '.md'));
            if (null !== $this->em->getRepository(Guide::class)->findOneBy(['slug' => $slug])) {
                continue;
            }
            $g = new Guide();
            [$g->slug, $g->titre, $g->resume, $g->contenu, $g->theme, $g->rang, $g->publie] = [$slug, $x['titre'], $x['resume'], trim($texte), $themes[$x['theme']], $rang, true];
            $this->em->persist($g);
            ++$n;
        }
        $this->em->flush();
        $io->success(0 === $n ? 'Tous les guides étaient déjà là.' : $n.' guides ajoutés.');

        return Command::SUCCESS;
    }
}
