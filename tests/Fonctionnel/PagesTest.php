<?php

declare(strict_types=1);

namespace App\Tests\Fonctionnel;

use App\Entity\Dossier;
use App\Entity\Guide;
use App\Entity\Note;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class PagesTest extends Socle
{
    private function commande(string $nom, array $x = []): CommandTester
    {
        $t = new CommandTester((new Application(static::$kernel))->find($nom));
        $t->execute($x);
        $this->em()->clear();

        return $t;
    }

    public function testLesPagesPubliquesEtLeursLiens(): void
    {
        $this->commande('app:guides:installer');
        $page = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(6, '.tableau li');
        self::assertSelectorCount(0, '.tableau a[href="#ecrire"]', 'chaque sujet mène à un guide');
        $liens = array_unique($page->filter('main a[href^="/"]')->extract(['href']));
        self::assertGreaterThan(9, \count($liens));
        foreach ([...$liens, '/confidentialite', '/recherche', '/robots.txt', '/sitemap.xml'] as $l) {
            $this->client->request('GET', $l);
            str_starts_with($l, '/mes-demandes') ? self::assertResponseRedirects('/entrer?vers='.strtok($l, '?')) : self::assertResponseIsSuccessful($l);
        }
        self::assertStringContainsString('/guides/facture-et-abonnement', (string) $this->client->getResponse()->getContent());
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        $this->client->request('GET', '/guides/inconnu');
        self::assertResponseStatusCodeSame(404);
    }

    /** 4 h pour une panne ou un domaine, 1 jour ouvré pour une question, 48 h pour un devis : la même règle partout. */
    public function testLesDelaisAnnonces(): void
    {
        $this->commande('app:guides:installer');
        $x = $this->client->request('GET', '/');
        self::assertSame(['4 heures', '4 heures', '1 jour ouvré', '1 jour ouvré', '1 jour ouvré', '1 jour ouvré'], $x->filter('.tableau li span')->each(static fn ($n) => str_replace("\u{a0}", ' ', trim($n->text()))));
        self::assertCount(2, $x->filter('.tableau li.vite'));
        self::assertMatchesRegularExpression('/devis chiffré arrive sous 48.heures/u', $x->filter('.tableau p')->text());
        foreach ($this->em()->getRepository(\App\Entity\Guide::class)->findAll() as $g) {
            self::assertStringNotContainsString('48', $g->contenu.$g->resume, $g->slug);
        }
    }

    public function testLaRechercheTrouveAvecLesMotsDuClient(): void
    {
        $this->commande('app:guides:installer');
        foreach (['mot de passe' => 'Je n’arrive pas à me connecter', 'photos' => 'Changer un texte ou une photo', 'resilier' => 'Ma facture ou mon abonnement', 'domaine' => 'Mon nom de domaine ne mène plus à mon site'] as $q => $titre) {
            $this->client->request('GET', '/recherche', ['q' => $q]);
            self::assertSelectorTextContains('.resultats li:first-child a', $titre, $q);
        }
        $this->client->request('GET', '/recherche', ['q' => '%']);
        self::assertSelectorNotExists('.resultats');
        $this->client->request('GET', '/recherche', ['q' => '<script>alert(1)</script>']);
        self::assertStringNotContainsString('<script>alert', (string) $this->client->getResponse()->getContent());
    }

    public function testUnGuideNExecuteRienEtUnBrouillonResteCache(): void
    {
        $this->commande('app:guides:installer');
        $g = $this->em()->getRepository(Guide::class)->findOneBy(['slug' => 'nom-de-domaine']);
        $g->contenu = "<script>alert(1)</script>\n\n[piège](javascript:alert(1))";
        $this->em()->flush();
        $this->client->request('GET', '/guides/nom-de-domaine');
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringNotContainsString('href="javascript', $html);
        $g->publie = false;
        $this->em()->flush();
        $this->client->request('GET', '/guides/nom-de-domaine');
        self::assertResponseStatusCodeSame(404);
        $this->connecter();
        $this->client->request('GET', '/guides/nom-de-domaine');
        self::assertResponseIsSuccessful();
    }

    public function testLaConsoleEstFermeeEtLaConnexionSeBloqueApresCinqEssais(): void
    {
        foreach (['/console', '/console/guides', '/console/compte', '/console/demandes/1'] as $u) {
            $this->client->request('GET', $u);
            self::assertResponseRedirects('/console/connexion');
        }
        $this->client->getCookieJar()->clear();
        $t = $this->commande('app:agent', ['courriel' => 'lea@axishumain.test', 'nom' => 'Léa']);
        self::assertSame(1, preg_match('/: (\S{20})\s*$/', trim($t->getDisplay()), $m), $t->getDisplay());
        $essai = function (string $mdp): void {
            $f = $this->client->request('GET', '/console/connexion')->selectButton('Se connecter')->form(['courriel' => 'lea@axishumain.test', 'mot_de_passe' => $mdp]);
            $this->client->submit($f);
        };
        $essai($m[1]);
        self::assertResponseRedirects('/console');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Demandes');
        $this->client->getCookieJar()->clear();
        for ($i = 0; $i < 6; ++$i) {
            $essai('faux');
            $this->client->followRedirect();
        }
        self::assertSelectorTextContains('.erreur', 'tentatives de connexion');
        $essai($m[1]);
        self::assertResponseRedirects('/console/connexion', null, 'même le bon mot de passe attend');
    }

    public function testLaBoiteEtLeDossier(): void
    {
        $this->connecter();
        $this->portail = static fn (string $m, string $u) => ['curseur' => 1, 'suite' => false, 'dossiers' => str_contains($u, 'source=aide')
            ? [self::demande('aide', plus: ['objet' => 'Mon site ne fonctionne pas', 'priorite' => 'urgente', 'echeance' => '2026-12-20T14:00:00+01:00'])]
            : [self::demande()]];
        $page = $this->client->request('GET', '/console');
        $page = $this->client->submit($page->selectButton('Relever maintenant')->form());
        $page = $this->client->followRedirect();
        self::assertSelectorCount(2, '.boite li');
        self::assertSelectorTextContains('.boite li:first-child', 'Mon site ne fonctionne pas');
        self::assertSelectorTextContains('.boite li:first-child em', 'en retard');
        $this->client->request('GET', '/console', ['source' => 'ticket']);
        self::assertSelectorCount(1, '.boite li');
        $page = $this->client->request('GET', '/console', ['q' => 'rien', 'etat' => 'resolu']);
        self::assertSelectorCount(2, '.boite li');

        $page = $this->client->click($page->filter('.boite a')->first()->link());
        self::assertStringContainsString('&lt;b&gt;rien&lt;/b&gt;', (string) $this->client->getResponse()->getContent());
        $this->client->submit($page->selectButton('Garder la note')->form(['note' => 'Vu au téléphone']));
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.notes', 'Vu au téléphone');
        self::assertSame(1, $this->em()->getRepository(Note::class)->count([]));
        $this->client->submit($page->selectButton('Envoyer')->form(['contenu' => '   ']));
        self::assertResponseStatusCodeSame(422);

        $id = $this->em()->getRepository(Dossier::class)->findOneBy([])->getId();
        foreach (['reponse', 'etat', 'note'] as $a) {
            $this->client->request('POST', '/console/demandes/'.$id.'/'.$a, ['contenu' => 'x', 'note' => 'x', 'etat' => 'resolu']);
            self::assertNotSame(200, $this->client->getResponse()->getStatusCode());
        }
        self::assertSame(1, $this->em()->getRepository(Note::class)->count([]), 'sans jeton, rien ne se passe');
    }

    public function testEcrireUnGuidePuisLeSupprimer(): void
    {
        $this->commande('app:guides:installer');
        $this->connecter();
        $page = $this->client->request('GET', '/console/guides/nouveau');
        $theme = $page->filter('#guide_theme option')->eq(1)->attr('value');
        $this->client->submit($page->selectButton('Enregistrer')->form(['guide[titre]' => 'L’été, on ferme', 'guide[theme]' => $theme, 'guide[resume]' => 'Afficher une fermeture.', 'guide[contenu]' => '## Étape', 'guide[publie]' => true]));
        self::assertResponseRedirects();
        $this->client->followRedirect();
        $this->client->request('GET', '/guides/l-ete-on-ferme');
        self::assertResponseIsSuccessful();
        $g = $this->em()->getRepository(Guide::class)->findOneBy(['slug' => 'l-ete-on-ferme']);
        $page = $this->client->request('GET', '/console/guides/'.$g->getId());
        $this->client->submit($page->selectButton('Supprimer définitivement')->form());
        self::assertResponseRedirects('/console/guides');
        self::assertNull($this->em()->getRepository(Guide::class)->findOneBy(['slug' => 'l-ete-on-ferme']));
    }

    public function testChangerSonMotDePasse(): void
    {
        $a = $this->connecter();
        $avant = $a->getPassword();
        $page = $this->client->request('GET', '/console/compte');
        $b = $page->selectButton('Changer le mot de passe');
        $this->client->submit($b->form(['form[actuel]' => 'faux', 'form[nouveau][first]' => 'une autre phrase', 'form[nouveau][second]' => 'une autre phrase']));
        self::assertResponseStatusCodeSame(422);
        $this->client->submit($b->form(['form[actuel]' => 'une phrase de passe', 'form[nouveau][first]' => 'une autre phrase', 'form[nouveau][second]' => 'une autre phrase']));
        self::assertResponseRedirects();
        self::assertNotSame($avant, $this->em()->getRepository(\App\Entity\Agent::class)->findOneBy([])->getPassword());
    }
}
