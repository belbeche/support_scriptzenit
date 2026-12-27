<?php

declare(strict_types=1);

namespace App\Controller\Console;

use App\Entity\Guide;
use App\Entity\Theme;
use App\Form\GuideType;
use App\Form\ThemeType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/console/guides')]
final class GuideController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'console_guides', methods: ['GET'])]
    public function liste(): Response
    {
        return $this->render('console/guides.html.twig', ['themes' => $this->em->getRepository(Theme::class)->findBy([], ['rang' => 'ASC', 'titre' => 'ASC'])]);
    }

    #[Route('/nouveau', name: 'console_guide_nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $r): Response
    {
        return $this->editer($r, new Guide());
    }

    #[Route('/{id}', name: 'console_guide', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function modifier(Request $r, Guide $guide): Response
    {
        return $this->editer($r, $guide);
    }

    #[Route('/{id}/supprimer', name: 'console_guide_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('supprimer')]
    public function supprimer(Guide $guide): Response
    {
        $this->em->remove($guide);
        $this->em->flush();
        $this->addFlash('ok', 'Guide supprimé.');

        return $this->redirectToRoute('console_guides');
    }

    #[Route('/themes/nouveau', name: 'console_theme_nouveau', methods: ['GET', 'POST'])]
    public function nouveauTheme(Request $r): Response
    {
        return $this->editerTheme($r, new Theme());
    }

    #[Route('/themes/{id}', name: 'console_theme', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function modifierTheme(Request $r, Theme $theme): Response
    {
        return $this->editerTheme($r, $theme);
    }

    #[Route('/themes/{id}/supprimer', name: 'console_theme_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('supprimer')]
    public function supprimerTheme(Theme $theme): Response
    {
        if (!$theme->getGuides()->isEmpty()) {
            $this->addFlash('non', 'Ce thème contient encore des guides. Déplacez-les d’abord.');

            return $this->redirectToRoute('console_theme', ['id' => $theme->getId()]);
        }
        $this->em->remove($theme);
        $this->em->flush();
        $this->addFlash('ok', 'Thème supprimé.');

        return $this->redirectToRoute('console_guides');
    }

    private function editer(Request $r, Guide $g): Response
    {
        $form = $this->createForm(GuideType::class, $g)->handleRequest($r);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($g);
            $this->em->flush();
            $this->addFlash('ok', $g->publie ? 'Guide enregistré, visible sur le site.' : 'Brouillon enregistré.');

            return $this->redirectToRoute('console_guide', ['id' => $g->getId()]);
        }

        return $this->render('console/guide.html.twig', ['form' => $form, 'g' => $g]);
    }

    private function editerTheme(Request $r, Theme $t): Response
    {
        $form = $this->createForm(ThemeType::class, $t)->handleRequest($r);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($t);
            $this->em->flush();
            $this->addFlash('ok', 'Thème enregistré.');

            return $this->redirectToRoute('console_guides');
        }

        return $this->render('console/theme.html.twig', ['form' => $form, 't' => $t]);
    }
}
