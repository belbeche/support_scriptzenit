<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Theme;
use App\Repository\GuideRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Ce que voit le public : trouver la réponse seul, ou savoir où écrire. */
final class AideController extends AbstractController
{
    private const URGENT = '4 heures';
    private const QUESTION = '1 jour ouvré';

    /**
     * Les sujets et les délais annoncés dans l'espace client d'axishumain.fr
     * (App\Saas\Entity\DemandeAide::sujets et App\Support\Delais). Si l'un change
     * là-bas, il change ici.
     */
    private const SUJETS = [
        ['Mon site ne fonctionne pas', self::URGENT, 'mon-site-ne-fonctionne-pas'],
        ['Mon nom de domaine', self::URGENT, 'nom-de-domaine'],
        ['Corriger un texte, changer une photo', self::QUESTION, 'changer-un-texte-ou-une-photo'],
        ['Horaires, téléphone, prestations, pages', self::QUESTION, 'horaires-prestations-et-pages'],
        ['Facturation ou abonnement', self::QUESTION, 'facture-et-abonnement'],
        ['Autre chose', self::QUESTION, 'bien-decrire-sa-demande'],
    ];

    public function __construct(private readonly GuideRepository $guides, private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/', name: 'accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        $publies = array_column($this->guides->createQueryBuilder('g')->select('g.slug')->where('g.publie = true')->getQuery()->getArrayResult(), 'slug');

        return $this->render('public/accueil.html.twig', [
            'sujets' => array_map(static fn (array $s) => ['nom' => $s[0], 'delai' => $s[1], 'vite' => self::URGENT === $s[1], 'guide' => \in_array($s[2], $publies, true) ? $s[2] : null], self::SUJETS),
            'themes' => $this->themes(),
        ]);
    }

    #[Route('/recherche', name: 'recherche', methods: ['GET'])]
    public function recherche(Request $r): Response
    {
        $q = trim(mb_substr($r->query->getString('q'), 0, 120));

        return $this->render('public/recherche.html.twig', ['q' => $q, 'resultats' => $this->guides->chercher($q), 'themes' => $this->themes()]);
    }

    #[Route('/guides/{slug}', name: 'guide', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function guide(string $slug): Response
    {
        $g = $this->guides->findOneBy(['slug' => $slug]);
        // Un brouillon n'est visible que de l'équipe.
        if (null === $g || (!$g->publie && !$this->isGranted('ROLE_AGENT'))) {
            throw $this->createNotFoundException();
        }

        return $this->render('public/guide.html.twig', ['guide' => $g, 'voisins' => array_filter($g->theme->publies(), static fn ($v) => $v !== $g)]);
    }

    #[Route('/confidentialite', name: 'confidentialite', methods: ['GET'])]
    public function confidentialite(): Response
    {
        return $this->render('public/confidentialite.html.twig');
    }

    #[Route('/robots.txt', name: 'robots', methods: ['GET'])]
    public function robots(): Response
    {
        return new Response("User-agent: *\nDisallow: /console\nDisallow: /mes-demandes\nDisallow: /entrer\nDisallow: /recherche\nSitemap: ".$this->generateUrl('plan', [], UrlGeneratorInterface::ABSOLUTE_URL)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    #[Route('/sitemap.xml', name: 'plan', methods: ['GET'])]
    public function plan(): Response
    {
        return $this->render('public/plan.xml.twig', ['guides' => $this->guides->findBy(['publie' => true], ['slug' => 'ASC'])], new Response('', 200, ['Content-Type' => 'application/xml; charset=UTF-8']));
    }

    /** @return list<Theme> les thèmes qui ont au moins un guide à lire */
    private function themes(): array
    {
        $t = $this->em->createQueryBuilder()->select('t', 'g')->from(Theme::class, 't')->join('t.guides', 'g')->where('g.publie = true')
            ->orderBy('t.rang', 'ASC')->addOrderBy('g.rang', 'ASC')->getQuery()->getResult();

        return array_values($t);
    }
}
