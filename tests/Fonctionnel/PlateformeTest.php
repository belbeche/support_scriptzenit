<?php

declare(strict_types=1);

namespace App\Tests\Fonctionnel;

use App\Liaison\Plateforme;
use App\Liaison\Synchro;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PlateformeTest extends Socle
{
    /** @return array<string, mixed> comme App\Support\Gestion::etat dans portfolio_wee */
    private static function etat(bool $pause = false): array
    {
        return [
            'le' => '2026-12-28T00:10:00+01:00',
            'controles' => [
                ['groupe' => 'Fiabilité', 'nom' => 'Base de données', 'etat' => 'ok', 'detail' => 'Répond en 2 ms.', 'geste' => '', 'lien' => null],
                ['groupe' => 'Fiabilité', 'nom' => 'Copie hors du serveur', 'etat' => 'ko', 'detail' => 'Aucune copie <b>hors</b> du serveur.', 'geste' => 'Téléchargez la dernière sauvegarde.', 'lien' => 'https://axishumain.fr/admin/monitoring'],
                ['groupe' => 'Paiement', 'nom' => 'Carte bancaire', 'etat' => 'faire', 'detail' => 'Stripe est en mode test.', 'geste' => 'Ajoutez les clés.', 'lien' => 'javascript:alert(1)'],
            ],
            'sites' => [['nom' => 'Garage Martin', 'adresse' => 'https://garage.test/', 'ok' => false, 'ms' => 0, 'motif' => 'Code 500.', 'depuis' => '2026-12-27T22:00:00+01:00']],
            'sitesLe' => '2026-12-27T23:00:00+01:00',
            'vitesse' => ['pages' => 1200, 'median' => 90, 'lent' => 400, 'erreurs' => 0],
            'incidents' => [['le' => '2026-12-27T22:00:00+01:00', 'quoi' => 'Sites en service', 'ok' => false, 'fait' => '1 site ne répond pas.']],
            'agents' => [
                ['cle' => 'photographe', 'nom' => 'Photographe', 'role' => 'Photographie les réalisations.', 'ok' => true, 'le' => null, 'pause' => $pause, 'pausable' => true],
                ['cle' => 'veille', 'nom' => 'Veilleur', 'role' => 'Surveille.', 'ok' => true, 'le' => '2026-12-27T23:00:00+01:00', 'pause' => false, 'pausable' => false],
            ],
            'attente' => [['nom' => 'Personnes bloquées par une erreur', 'nombre' => 2, 'geste' => null, 'lien' => 'https://axishumain.fr/admin/monitoring'], ['nom' => 'Courriels à renvoyer', 'nombre' => 1, 'geste' => 'courriels', 'lien' => null]],
        ];
    }

    public function testLEtatDeLaPlateformeEtSesGestes(): void
    {
        $this->client->request('GET', '/console/plateforme');
        self::assertResponseRedirects('/console/connexion');
        $this->connecter();
        $this->portail = static fn (string $m, string $u, array $c) => 'GET' === $m ? self::etat() : ['dit' => 'Photographe : en pause.', 'etat' => self::etat(true)];
        $page = $this->client->request('GET', '/console/plateforme');
        self::assertResponseIsSuccessful();
        self::assertStringEndsWith('/api/support/v1/gestion', $this->appels[0]['adresse']);
        self::assertSelectorTextContains('.groupe--ko', 'Téléchargez la dernière sauvegarde.');
        self::assertSelectorTextContains('.groupe--ko', 'copie <b>hors</b>');
        self::assertSelectorTextContains('.compte', '1');
        self::assertStringNotContainsString('javascript:', (string) $this->client->getResponse()->getContent());
        self::assertSelectorTextContains('main', 'Code 500. Depuis le 27/12 à 22:00.');
        self::assertCount(1, $page->selectButton('Mettre en pause : Photographe'));
        self::assertCount(0, $page->selectButton('Mettre en pause : Veilleur'));

        $this->appels = [];
        $this->client->submit($page->selectButton('Mettre en pause : Photographe')->form());
        self::assertSame(['pause' => true, 'agent' => 'Camille'], $this->appels[0]['corps']);
        self::assertStringEndsWith('/gestion/taches/photographe', $this->appels[0]['adresse']);
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.avis--ok', 'en pause');
        self::assertCount(1, $this->appels, 'l’état rendu par le geste suffit, pas de second appel');
        $this->client->submit($page->selectButton('Relancer : Photographe')->form());
        self::assertFalse($this->appels[1]['corps']['pause']);
        foreach (['Vérifier les sites' => 'sites', 'Refaire les pages publiques' => 'pages', 'Renvoyer maintenant' => 'courriels'] as $b => $g) {
            $this->client->submit($this->client->request('GET', '/console/plateforme')->selectButton($b)->form());
            self::assertStringEndsWith('/gestion/'.$g, end($this->appels)['adresse']);
        }
        $n = \count($this->appels);
        $this->client->request('POST', '/console/plateforme/pages');
        self::assertCount($n, $this->appels, 'sans jeton, rien ne part');
    }

    public function testEnPanneLeDernierEtatResteAvecLaRaison(): void
    {
        $this->connecter();
        $p = static::getContainer()->get(Plateforme::class);
        $this->portail = static fn () => self::etat();
        self::assertTrue($p->rafraichir());
        $this->portail = static fn () => new MockResponse('', ['error' => 'panne']);
        self::assertFalse($p->rafraichir());
        $this->client->request('GET', '/console/plateforme');
        self::assertSelectorTextContains('.avis--non', 'axishumain.fr ne répond pas. Ce qui suit date du dernier état reçu.');
        self::assertSelectorTextContains('main', 'Garage Martin');

        $this->portail = static fn () => ['le' => '2026-12-28T00:00:00+01:00'];
        self::assertFalse($p->rafraichir());
        self::assertStringContainsString('incomplet', (string) $p->vue()['erreur']);
        self::assertNotNull($p->vue()['etat'], 'un état incomplet ne remplace pas le bon');
    }

    public function testLaTachePlanifieeLeReleveSansFaireEchouerLesDemandes(): void
    {
        $this->portail = static fn (string $m, string $u) => str_contains($u, '/gestion') ? new MockResponse('{"erreur":"introuvable"}', ['http_code' => 404]) : ['curseur' => 1, 'suite' => false, 'toutRelire' => false, 'dossiers' => [], 'supprimes' => []];
        $t = new CommandTester((new Application(static::$kernel))->find('app:liaison:synchroniser'));
        self::assertSame(0, $t->execute([]), 'un axishumain.fr plus ancien ne bloque pas les demandes');
        self::assertStringContainsString('pas encore la version', (string) static::getContainer()->get(Plateforme::class)->vue()['erreur']);
        self::assertNull(static::getContainer()->get(Synchro::class)->suivi()->erreur);

        $this->portail = static fn (string $m, string $u) => str_contains($u, '/gestion') ? self::etat() : ['curseur' => 1, 'suite' => false, 'toutRelire' => false, 'dossiers' => [], 'supprimes' => []];
        $t->execute([]);
        $this->appels = [];
        $t->execute([]);
        self::assertCount(0, array_filter($this->appels, static fn (array $a) => str_contains($a['adresse'], '/gestion')), 'pas deux fois en dix minutes');
    }
}
