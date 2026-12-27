<?php

declare(strict_types=1);

namespace App\Controller\Console;

use App\Entity\Agent;
use App\Liaison\Plateforme;
use App\Liaison\Portail;
use App\Liaison\Refus;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** L'audit et la supervision d'axishumain.fr, et les gestes permis d'ici. */
#[Route('/console/plateforme')]
final class PlateformeController extends AbstractController
{
    public function __construct(private readonly Plateforme $plateforme, private readonly Portail $portail)
    {
    }

    #[Route('', name: 'console_plateforme', methods: ['GET'])]
    public function voir(): Response
    {
        $v = $this->plateforme->vue();
        if (null === $v['luLe'] && null === $v['erreur'] && $this->portail->relie()) {
            $this->plateforme->rafraichir();
            $v = $this->plateforme->vue();
        }

        return $this->render('console/plateforme.html.twig', $v + ['relie' => $this->portail->relie()]);
    }

    #[Route('/actualiser', name: 'console_plateforme_actualiser', methods: ['POST'])]
    #[IsCsrfTokenValid('plateforme')]
    public function actualiser(): Response
    {
        if ($this->plateforme->rafraichir()) {
            $this->addFlash('ok', 'L’état de la plateforme est à jour.');
        }

        return $this->redirectToRoute('console_plateforme');
    }

    #[Route('/{geste}', name: 'console_plateforme_geste', requirements: ['geste' => 'sites|pages|courriels'], methods: ['POST'])]
    #[IsCsrfTokenValid('plateforme')]
    public function geste(string $geste, #[CurrentUser] Agent $agent): Response
    {
        return $this->tenter(fn () => $this->plateforme->faire($geste, $agent->getNom()));
    }

    #[Route('/taches/{cle}', name: 'console_plateforme_tache', requirements: ['cle' => '[a-z]+'], methods: ['POST'])]
    #[IsCsrfTokenValid('plateforme')]
    public function tache(string $cle, Request $r, #[CurrentUser] Agent $agent): Response
    {
        return $this->tenter(fn () => $this->plateforme->pause($cle, 'pause' === $r->request->getString('vers'), $agent->getNom()));
    }

    /** @param callable(): string $geste */
    private function tenter(callable $geste): Response
    {
        try {
            $this->addFlash('ok', $geste());
        } catch (Refus $e) {
            $this->addFlash('non', $e->getMessage());
        }

        return $this->redirectToRoute('console_plateforme');
    }
}
