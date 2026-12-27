<?php

declare(strict_types=1);

namespace App\Controller;

use App\Client\Client;
use App\Client\Entree;
use App\Entity\Dossier;
use App\Liaison\Portail;
use App\Liaison\Refus;
use App\Liaison\Synchro;
use App\Repository\DossierRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Uid\Uuid;

/** L'espace du client : ses demandes, nos réponses, et de quoi écrire. */
final class ClientController extends AbstractController
{
    private const LONGUEUR = 4000;
    private const POIDS = 5 * 1024 * 1024;
    private const FICHIERS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'txt', 'docx', 'xlsx', 'odt'];

    public function __construct(
        private readonly DossierRepository $dossiers,
        private readonly Portail $portail,
        private readonly Synchro $synchro,
        private readonly RateLimiterFactoryInterface $clientEcritLimiter,
        #[Autowire('%env(AXIS_SITE)%')] private readonly string $axis,
    ) {
    }

    /** Le mot de passe ne se tape que sur axishumain.fr. Déjà connecté là-bas, on revient aussitôt. */
    #[Route('/entrer', name: 'client_entrer', methods: ['GET'])]
    public function entrer(Request $r): Response
    {
        $vers = $r->query->getString('vers');
        if ($this->getUser() instanceof Client) {
            return $this->redirect(Entree::chemin($vers));
        }

        return $this->redirect(rtrim($this->axis, '/').'/support/entrer?etat='.Entree::partir($r->getSession(), $vers));
    }

    /** Jamais atteinte : App\Client\Entree répond avant. */
    #[Route('/entree', name: 'client_entree', methods: ['GET'])]
    public function entree(): Response
    {
        return $this->redirectToRoute('client_demandes');
    }

    #[Route('/connexion', name: 'client_porte', methods: ['GET'])]
    public function porte(): Response
    {
        return $this->render('client/porte.html.twig', ['sorti' => false]);
    }

    #[Route('/mes-demandes/sortir', name: 'client_sortir', methods: ['POST'])]
    #[IsCsrfTokenValid('client')]
    public function sortir(Security $securite): Response
    {
        $securite->logout(false);

        return $this->render('client/porte.html.twig', ['sorti' => true]);
    }

    #[Route('/mes-demandes', name: 'client_demandes', methods: ['GET'])]
    public function liste(#[CurrentUser] Client $moi): Response
    {
        return $this->render('client/liste.html.twig', ['dossiers' => $this->dossiers->duClient($moi->ref)]);
    }

    #[Route('/mes-demandes/nouvelle', name: 'client_nouvelle', methods: ['GET', 'POST'])]
    public function nouvelle(Request $r, #[CurrentUser] Client $moi): Response
    {
        $choix = null;
        try {
            $choix = $this->portail->choix($moi->ref);
        } catch (Refus $x) {
            $panne = $this->pourquoi($x);
        }
        $texte = $this->texte($r);
        $pour = $r->isMethod('POST') ? $r->request->getString('pour') : $this->pourDefaut($choix, $r->query->getString('pour'));
        $vue = ['choix' => $choix, 'pour' => $pour, 'sujet' => $r->request->getString('sujet', $r->query->getString('sujet')), 'texte' => $texte, 'cle' => $this->cle($r), 'erreur' => $panne ?? null];
        if (!$r->isMethod('POST')) {
            return $this->render('client/nouvelle.html.twig', $vue, new Response('', null === $choix ? 503 : 200));
        }
        $this->jeton($r);
        [$source, $cible] = explode(':', $pour, 2) + [1 => ''];
        $erreur = $vue['erreur'] ?? match (true) {
            !\in_array($pour, $this->possibles($choix), true) => 'Choisissez ce que votre demande concerne.',
            'aide' === $source && !\in_array($vue['sujet'], array_column($choix['sujets'], 'cle'), true) => 'Choisissez un sujet : il fixe notre délai de réponse.',
            default => $this->verifier($r, $moi, $texte, $source),
        };
        if (null === $erreur) {
            try {
                return $this->merci($this->portail->demander($moi->ref, ['cle' => $vue['cle'], 'source' => $source, 'cible' => $cible, 'sujet' => $vue['sujet'], 'contenu' => $texte, 'fichier' => $this->fichier($r, $source)]), 'Votre demande est envoyée. Notre réponse s’affichera ici, et vous recevrez un e-mail.');
            } catch (Refus $x) {
                $erreur = $this->pourquoi($x);
            }
        }

        return $this->render('client/nouvelle.html.twig', ['erreur' => $erreur] + $vue, new Response('', 422));
    }

    #[Route('/mes-demandes/{source}/{ref}', name: 'client_demande', requirements: ['source' => 'aide|ticket', 'ref' => '[0-9a-f-]{36}'], methods: ['GET', 'POST'])]
    public function demande(Request $r, string $source, string $ref, #[CurrentUser] Client $moi): Response
    {
        // La demande d'un autre n'existe pas : même réponse que pour une adresse inventée.
        $d = $this->dossiers->findOneBy(['source' => $source, 'ref' => $ref, 'clientRef' => $moi->ref]) ?? throw $this->createNotFoundException();
        $texte = $this->texte($r);
        $cle = $this->cle($r);
        $erreur = null;
        if ($r->isMethod('POST')) {
            $this->jeton($r);
            if (null === $erreur = $this->verifier($r, $moi, $texte, $source)) {
                try {
                    return $this->merci($this->portail->continuer($moi->ref, $d, ['cle' => $cle, 'contenu' => $texte, 'fichier' => $this->fichier($r, $source)]), 'Votre message est envoyé.');
                } catch (Refus $x) {
                    $erreur = $this->pourquoi($x);
                }
            }
        }

        return $this->render('client/demande.html.twig', ['d' => $d, 'texte' => $texte, 'cle' => $cle, 'erreur' => $erreur], new Response('', null === $erreur ? 200 : 422));
    }

    /** @param array<string, mixed> $x */
    private function merci(array $x, string $bravo): Response
    {
        $ici = $this->synchro->inscrire($x);
        $this->addFlash('ok', $ici ? $bravo : $bravo.' Elle apparaît dans la liste d’ici quelques minutes.');

        return $ici ? $this->redirectToRoute('client_demande', ['source' => $x['source'], 'ref' => $x['ref'], '_fragment' => 'fin'], 303) : $this->redirectToRoute('client_demandes', [], 303);
    }

    private function verifier(Request $r, Client $moi, string $texte, string $source): ?string
    {
        $f = $r->files->get('fichier');
        $dit = match (true) {
            mb_strlen($texte) < 10 => 'Décrivez votre demande en quelques mots, pour que nous sachions quoi faire.',
            mb_strlen($texte) > self::LONGUEUR => 'Votre message dépasse 4 000 caractères. Coupez-le en deux.',
            !$f instanceof UploadedFile => null,
            'ticket' !== $source => 'Un fichier ne peut être joint qu’à la demande d’un projet. Retirez-le et décrivez ce qu’il montre.',
            !$f->isValid() || $f->getSize() > self::POIDS => 'Ce fichier est trop lourd : 5 Mo au plus.',
            !\in_array(strtolower($f->getClientOriginalExtension()), self::FICHIERS, true) => 'Ce type de fichier n’est pas accepté. Envoyez un PDF, une image, un texte, un document Word, Excel ou OpenDocument.',
            default => null,
        };

        return $dit ?? ($this->clientEcritLimiter->create($moi->ref)->consume()->isAccepted() ? null : 'Vous avez envoyé beaucoup de messages en peu de temps. Réessayez dans une heure, votre texte est gardé ici.');
    }

    /** @return array{nom: string, donnees: string}|null */
    private function fichier(Request $r, string $source): ?array
    {
        $f = $r->files->get('fichier');

        return 'ticket' === $source && $f instanceof UploadedFile ? ['nom' => $f->getClientOriginalName(), 'donnees' => base64_encode($f->getContent())] : null;
    }

    private function pourquoi(Refus $x): string
    {
        return match ($x->statut) {
            403 => 'Votre compte AxisHumain n’est plus ouvert. Écrivez à contact@axishumain.fr.',
            404 => 'Cette demande a été effacée sur axishumain.fr. Copiez votre message et faites-en une nouvelle.',
            422 => 'Votre envoi a été refusé'.(preg_match('/ : (.+)$/su', $x->getMessage(), $m) ? ' : '.$m[1] : '.'),
            default => 'axishumain.fr ne répond pas pour le moment. Rien n’est perdu : réessayez dans quelques minutes, ou écrivez à contact@axishumain.fr.',
        };
    }

    private function texte(Request $r): string
    {
        return trim(str_replace("\r\n", "\n", $r->request->getString('contenu')));
    }

    /** La même clé tant que le formulaire est le même : envoyé deux fois, il ne compte qu'une. */
    private function cle(Request $r): string
    {
        return Uuid::isValid($c = $r->request->getString('cle')) ? $c : (string) Uuid::v4();
    }

    private function jeton(Request $r): void
    {
        $this->isCsrfTokenValid('client', $r->request->getString('_token')) ?: throw $this->createAccessDeniedException();
    }

    /** @param array<string, list<array<string, mixed>>>|null $c @return list<string> */
    private function possibles(?array $c): array
    {
        return [...array_map(static fn ($s) => 'aide:'.$s['cle'], $c['sites'] ?? []), ...array_map(static fn ($p) => 'ticket:'.$p['cle'], $c['projets'] ?? []), 'aide:'];
    }

    private function pourDefaut(?array $c, string $voulu): string
    {
        $p = $this->possibles($c);

        return array_values(array_filter($p, static fn ($x) => 'projet' === $voulu && str_starts_with($x, 'ticket:')))[0] ?? $p[0];
    }
}
