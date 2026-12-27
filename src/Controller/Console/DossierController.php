<?php

declare(strict_types=1);

namespace App\Controller\Console;

use App\Entity\Agent;
use App\Entity\Dossier;
use App\Entity\Envoi;
use App\Entity\Note;
use App\Liaison\Portail;
use App\Liaison\Synchro;
use App\Repository\DossierRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/console')]
final class DossierController extends AbstractController
{
    private const LONGUEUR = 10000;

    public function __construct(
        private readonly DossierRepository $dossiers,
        private readonly EntityManagerInterface $em,
        private readonly Synchro $synchro,
        private readonly Portail $portail,
    ) {
    }

    #[Route('', name: 'console', methods: ['GET'])]
    public function boite(Request $r): Response
    {
        $etat = $r->query->getString('etat', Dossier::A_TRAITER);
        $etat = isset(Dossier::ETATS[$etat]) ? $etat : Dossier::A_TRAITER;
        $source = $r->query->getString('source');
        $source = isset(Dossier::SOURCES[$source]) ? $source : null;
        $q = trim(mb_substr($r->query->getString('q'), 0, 120));
        $page = max(1, $r->query->getInt('page', 1));
        $liste = $this->dossiers->boite($etat, $source, $q, $page);

        return $this->render('console/boite.html.twig', [
            'dossiers' => $liste,
            'pages' => max(1, (int) ceil(\count($liste) / DossierRepository::PAR_PAGE)),
            'page' => $page, 'etat' => $etat, 'source' => $source, 'q' => $q,
            'suivi' => $this->synchro->suivi(),
            'relie' => $this->portail->relie(),
            'coinces' => $this->em->getRepository(Envoi::class)->count(['bloque' => true]),
            'enAttente' => $this->em->getRepository(Envoi::class)->count([]),
        ]);
    }

    #[Route('/relever', name: 'console_relever', methods: ['POST'])]
    #[IsCsrfTokenValid('relever')]
    public function relever(): Response
    {
        $this->synchro->envoyer();
        $this->synchro->relever()
            ? $this->addFlash('ok', 'La boîte est à jour.')
            : $this->addFlash('non', (string) $this->synchro->suivi()->erreur);

        return $this->redirectToRoute('console');
    }

    #[Route('/demandes/{id}', name: 'console_dossier', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function voir(Dossier $dossier): Response
    {
        return $this->afficher($dossier);
    }

    #[Route('/demandes/{id}/reponse', name: 'console_repondre', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('dossier')]
    public function repondre(Request $r, Dossier $dossier, #[CurrentUser] Agent $agent): Response
    {
        $texte = trim(str_replace("\r\n", "\n", $r->request->getString('contenu')));
        if ('' === $texte || mb_strlen($texte) > self::LONGUEUR) {
            return $this->afficher($dossier, $texte, '' === $texte ? 'Écrivez votre réponse avant de l’envoyer.' : 'Cette réponse dépasse 10 000 caractères. Coupez-la en deux.');
        }
        $this->em->persist(new Envoi($dossier, Envoi::REPONSE, $texte, $agent->getNom()));
        if ($r->request->has('terminer')) {
            $this->em->persist(new Envoi($dossier, Envoi::ETAT, 'resolu', $agent->getNom()));
        }

        return $this->partir($dossier, 'Réponse envoyée à '.$dossier->clientNom.'.');
    }

    #[Route('/demandes/{id}/etat', name: 'console_etat', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('dossier')]
    public function etat(Request $r, Dossier $dossier, #[CurrentUser] Agent $agent): Response
    {
        $etat = 'resolu' === $r->request->getString('etat') ? 'resolu' : 'ouvert';
        $this->em->persist(new Envoi($dossier, Envoi::ETAT, $etat, $agent->getNom()));

        return $this->partir($dossier, 'resolu' === $etat ? 'Demande terminée.' : 'Demande rouverte.');
    }

    #[Route('/demandes/{id}/note', name: 'console_note', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('dossier')]
    public function note(Request $r, Dossier $dossier, #[CurrentUser] Agent $agent): Response
    {
        $texte = trim(mb_substr($r->request->getString('note'), 0, self::LONGUEUR));
        if ('' !== $texte) {
            $this->em->persist(new Note($dossier, $agent->getNom(), $texte));
            $this->em->flush();
        }

        return $this->redirectToRoute('console_dossier', ['id' => $dossier->getId(), '_fragment' => 'notes']);
    }

    /** Un envoi refusé : le relancer, ou l'abandonner. */
    #[Route('/envois/{id}', name: 'console_envoi', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('dossier')]
    public function envoi(Request $r, Envoi $envoi): Response
    {
        $dossier = $envoi->dossier;
        if ('abandonner' === $r->request->getString('action')) {
            $dossier->envois->removeElement($envoi);
            $this->em->flush();
            $this->addFlash('ok', 'Envoi abandonné. Le client n’a rien reçu.');

            return $this->redirectToRoute('console_dossier', ['id' => $dossier->getId()]);
        }
        $envoi->relancer();

        return $this->partir($dossier, 'C’est parti.');
    }

    private function partir(Dossier $dossier, string $bravo): Response
    {
        $this->em->flush();
        $id = $dossier->getId();
        $this->synchro->envoyer($dossier);
        if (!$this->em->contains($dossier)) {
            $this->addFlash('non', 'Cette demande a été effacée sur axishumain.fr. Elle a donc été retirée d’ici.');

            return $this->redirectToRoute('console');
        }
        $dossier->envois->isEmpty()
            ? $this->addFlash('ok', $bravo)
            : $this->addFlash('non', 'C’est enregistré, mais pas encore parti. Le détail est à la fin de la conversation.');

        return $this->redirectToRoute('console_dossier', ['id' => $id, '_fragment' => 'fin']);
    }

    private function afficher(Dossier $dossier, string $texte = '', ?string $erreur = null): Response
    {
        return $this->render('console/dossier.html.twig', ['d' => $dossier, 'autres' => $this->dossiers->duMemeClient($dossier), 'texte' => $texte, 'erreur' => $erreur], new Response('', $erreur ? 422 : 200));
    }
}
