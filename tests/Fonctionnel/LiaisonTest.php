<?php

declare(strict_types=1);

namespace App\Tests\Fonctionnel;

use App\Entity\Dossier;
use App\Entity\Envoi;
use App\Entity\Message;
use App\Entity\Note;
use App\Liaison\Synchro;
use Symfony\Component\HttpClient\Response\MockResponse;

final class LiaisonTest extends Socle
{
    private function synchro(): Synchro
    {
        return static::getContainer()->get(Synchro::class);
    }

    /** @param list<array<string, mixed>> $demandes */
    private function inventaire(array $demandes, int $curseur = 5): void
    {
        $this->portail = static fn (string $m, string $u) => ['curseur' => $curseur, 'suite' => false, 'toutRelire' => false, 'supprimes' => [],
            'dossiers' => array_values(array_filter($demandes, static fn ($d) => !str_contains($u, 'source=') || str_contains($u, 'source='.$d['source'])))];
    }

    public function testLePremierPassageLitToutPuisSeulementLaSuite(): void
    {
        $this->inventaire([$a = self::demande(), self::demande('aide')]);
        self::assertTrue($this->synchro()->relever());
        self::assertSame(2, $this->em()->getRepository(Dossier::class)->count([]));
        $d = $this->em()->getRepository(Dossier::class)->findOneBy(['ref' => $a['ref']]);
        self::assertSame('zoe@garage.test', $d->clientCourriel);
        self::assertSame('2026-12-20 09:00', $d->creeLe->format('Y-m-d H:i'), 'rangé en UTC');

        $this->appels = [];
        $a['etat'] = 'attente_client';
        $a['messages'][] = ['ref' => 'b7e1c1f0-0000-4000-8000-000000000001', 'cle' => null, 'auteur' => 'support', 'nom' => 'AxisHumain', 'contenu' => 'Corrigé.', 'le' => '2026-12-20T11:00:00+01:00'];
        $this->portail = static fn () => ['curseur' => 9, 'suite' => false, 'toutRelire' => false, 'dossiers' => [$a], 'supprimes' => []];
        self::assertTrue($this->synchro()->relever());
        self::assertCount(1, $this->appels);
        self::assertStringContainsString('/changements?apres=5', $this->appels[0]['adresse']);
        self::assertSame(9, $this->synchro()->suivi()->curseur);
        $this->em()->clear();
        $d = $this->em()->getRepository(Dossier::class)->findOneBy(['ref' => $a['ref']]);
        self::assertSame('attente_client', $d->etat);
        self::assertCount(2, $d->messages);
    }

    public function testUneDemandeEffaceeLaBasEmporteSesNotes(): void
    {
        $this->inventaire([$a = self::demande(), self::demande()]);
        $this->synchro()->relever();
        $d = $this->em()->getRepository(Dossier::class)->findOneBy(['ref' => $a['ref']]);
        $this->em()->persist(new Note($d, 'Camille', 'rappeler jeudi'));
        $this->em()->flush();
        $this->portail = static fn () => ['curseur' => 6, 'suite' => false, 'toutRelire' => false, 'dossiers' => [], 'supprimes' => [['source' => 'ticket', 'ref' => $a['ref']]]];
        $this->synchro()->relever();
        $this->em()->clear();
        self::assertSame(1, $this->em()->getRepository(Dossier::class)->count([]));
        self::assertSame(0, $this->em()->getRepository(Note::class)->count([]));
        self::assertSame(1, $this->em()->getRepository(Message::class)->count([]));
    }

    public function testLaRelectureCompleteEffaceCeQuiManqueSaufSiCaBougeOuSiToutEstVide(): void
    {
        $this->inventaire([$a = self::demande(), $b = self::demande(), $c = self::demande()]);
        $this->synchro()->relever();

        // Le curseur avance pendant la lecture : on ne conclut rien.
        $n = 5;
        $this->portail = static function (string $m, string $u) use (&$n, $a) {
            return ['curseur' => ++$n, 'suite' => false, 'dossiers' => str_contains($u, 'ticket') ? [$a] : []];
        };
        self::assertTrue($this->synchro()->relever(true));
        self::assertSame(3, $this->em()->getRepository(Dossier::class)->count([]));

        // Tout a disparu d'un coup : plutôt une mauvaise adresse.
        $this->inventaire([]);
        self::assertFalse($this->synchro()->relever(true));
        self::assertStringContainsString('Rien n’a été effacé', (string) $this->synchro()->suivi()->erreur);
        self::assertSame(3, $this->em()->getRepository(Dossier::class)->count([]));

        $this->inventaire([$a, $b]);
        self::assertTrue($this->synchro()->relever(true));
        self::assertSame(2, $this->em()->getRepository(Dossier::class)->count([]));
        self::assertNull($this->synchro()->suivi()->erreur);
    }

    public function testLeSigneFaitReleverEtNeSertQuUneFois(): void
    {
        $this->inventaire([self::demande()]);
        $h = $this->signes('POST', '/liaison/signe');
        $this->client->request('POST', '/liaison/signe', server: $h);
        self::assertResponseStatusCodeSame(202);
        self::assertSame(1, $this->em()->getRepository(Dossier::class)->count([]));

        $this->client->request('POST', '/liaison/signe', server: $h);
        self::assertResponseStatusCodeSame(401, 'le même appel, rejoué');
        $this->client->request('POST', '/liaison/signe');
        self::assertResponseStatusCodeSame(401);
        $h = $this->signes('POST', '/liaison/signe');
        $h['HTTP_X_AXIS_HEURE'] = (string) (time() - 400);
        $this->client->request('POST', '/liaison/signe', server: $h);
        self::assertResponseStatusCodeSame(401);
    }

    public function testUneReponsePartAvecSaCleEtRevientDansLaConversation(): void
    {
        $this->inventaire([$a = self::demande()]);
        $this->synchro()->relever();
        $this->connecter();
        $id = $this->em()->getRepository(Dossier::class)->findOneBy([])->getId();
        $this->appels = [];
        $this->portail = static function (string $m, string $u, array $c) use (&$a) {
            if (isset($c['cle'])) {
                $a['etat'] = 'attente_client';
                $a['messages'][] = ['ref' => 'b7e1c1f0-0000-4000-8000-000000000002', 'cle' => $c['cle'], 'auteur' => 'support', 'nom' => $c['agent'], 'contenu' => $c['contenu'], 'le' => '2026-12-20T12:00:00+01:00'];
            } else {
                $a['etat'] = 'resolu';
            }

            return ['dossier' => $a];
        };
        $page = $this->client->request('GET', '/console/demandes/'.$id);
        $this->client->submit($page->selectButton('Envoyer et terminer')->form(['contenu' => "C’est réparé.\r\nBonne journée"]));
        self::assertResponseRedirects();
        self::assertCount(2, $this->appels);
        self::assertStringEndsWith('/dossiers/ticket/'.$a['ref'].'/reponses', $this->appels[0]['adresse']);
        self::assertSame("C’est réparé.\nBonne journée", $this->appels[0]['corps']['contenu']);
        self::assertSame('Camille', $this->appels[0]['corps']['agent']);
        self::assertSame(['etat' => 'resolu'], $this->appels[1]['corps']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.avis--ok', 'Réponse envoyée à Zoé Martin');
        self::assertSelectorTextContains('.messages .support', 'C’est réparé.');
        self::assertSelectorTextContains('.fil', 'Terminés');
        self::assertSame(0, $this->em()->getRepository(Envoi::class)->count([]));
    }

    public function testAxisInjoignableLaReponseAttendPuisRepartAvecLaMemeCle(): void
    {
        $this->inventaire([$a = self::demande()]);
        $this->synchro()->relever();
        $this->connecter();
        $id = $this->em()->getRepository(Dossier::class)->findOneBy([])->getId();
        $this->portail = static fn () => new MockResponse('', ['error' => 'panne']);
        $page = $this->client->request('GET', '/console/demandes/'.$id);
        $this->client->submit($page->selectButton('Envoyer')->form(['contenu' => 'Bonjour']));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.avis--non', 'pas encore parti');
        self::assertSelectorTextContains('.attend', 'Bonjour');
        $e = $this->em()->getRepository(Envoi::class)->findOneBy([]);
        $cle = $e->cle;
        self::assertFalse($e->bloque);
        self::assertSame(1, $e->essais);

        $this->appels = [];
        $this->synchro()->envoyer();
        self::assertCount(0, $this->appels, 'pas avant l’heure prévue');
        $e->relancer();
        $this->em()->flush();
        $this->portail = static fn () => ['dossier' => $a];
        $this->synchro()->envoyer();
        self::assertSame($cle, $this->appels[0]['corps']['cle']);
        self::assertSame(0, $this->em()->getRepository(Envoi::class)->count([]));
    }

    public function testUnRefusDefinitifSeVoitEtSAbandonne(): void
    {
        $this->inventaire([self::demande()]);
        $this->synchro()->relever();
        $this->connecter();
        $id = $this->em()->getRepository(Dossier::class)->findOneBy([])->getId();
        $this->portail = static fn () => new MockResponse('{"erreur":"réponse vide"}', ['http_code' => 422]);
        $page = $this->client->request('GET', '/console/demandes/'.$id);
        $this->client->submit($page->selectButton('Envoyer')->form(['contenu' => 'Bonjour']));
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.attend .erreur', 'réponse vide');
        $this->client->submit($page->selectButton('Abandonner cet envoi')->form());
        self::assertSame(0, $this->em()->getRepository(Envoi::class)->count([]));
    }

    public function testRepondreAUneDemandeEffaceeLaRetire(): void
    {
        $this->inventaire([self::demande()]);
        $this->synchro()->relever();
        $this->connecter();
        $id = $this->em()->getRepository(Dossier::class)->findOneBy([])->getId();
        $this->portail = static fn () => new MockResponse('{"erreur":"dossier supprimé"}', ['http_code' => 404]);
        $page = $this->client->request('GET', '/console/demandes/'.$id);
        $this->client->submit($page->selectButton('Envoyer')->form(['contenu' => 'Bonjour']));
        self::assertResponseRedirects('/console');
        self::assertSame(0, $this->em()->getRepository(Dossier::class)->count([]));
    }
}
