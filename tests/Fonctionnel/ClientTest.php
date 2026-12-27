<?php

declare(strict_types=1);

namespace App\Tests\Fonctionnel;

use App\Entity\Dossier;
use App\Entity\Note;
use App\Liaison\Synchro;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

/** Le client se connecte avec son compte axishumain.fr et ne voit que ses demandes. */
final class ClientTest extends Socle
{
    private const CHOIX = [
        'sites' => [['cle' => 'garage-martin', 'nom' => 'Garage Martin']],
        'projets' => [['cle' => '0d5a3c52-1111-4222-8333-444455556666', 'nom' => 'Site vitrine']],
        'sujets' => [['cle' => 'panne', 'nom' => 'Mon site ne fonctionne pas', 'delai' => '4 heures', 'presse' => true], ['cle' => 'texte', 'nom' => 'Corriger un texte', 'delai' => '1 jour ouvré', 'presse' => false]],
    ];

    public function testLaConnexionPasseParAxishumainEtRevientSurLaBonnePage(): void
    {
        $ref = (string) Uuid::v4();
        $this->client->request('GET', '/mes-demandes/aide/'.$ref);
        self::assertResponseRedirects('/entrer?vers=/mes-demandes/aide/'.$ref);
        $this->client->followRedirect();
        $vers = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('~^https://axishumain\.fr/support/entrer\?etat=[a-f0-9]{32}$~', $vers);
        $etat = substr($vers, -32);

        // Un lien piégé, envoyé par quelqu'un d'autre, n'ouvre rien : le code n'est même pas présenté.
        $this->client->request('GET', '/entree?code=abc&etat='.str_repeat('0', 32));
        self::assertResponseRedirects('/connexion');
        self::assertCount(0, $this->appels);

        $this->portail = static fn () => ['client' => ['ref' => 'compte-1', 'nom' => 'Zoé Martin', 'courriel' => 'zoe@garage.test']];
        $this->client->request('GET', '/entree?code=abc&etat='.$etat);
        self::assertResponseRedirects('/mes-demandes/aide/'.$ref);
        self::assertSame(['code' => 'abc'], $this->appels[0]['corps']);
        $this->client->request('GET', '/entree?code=abc&etat='.$etat);
        self::assertResponseRedirects('/connexion', null, 'un état ne sert qu’une fois');

        $this->client->request('GET', '/mes-demandes');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSelectorTextContains('footer', 'zoe@garage.test');
        $this->client->request('GET', '/console');
        self::assertResponseRedirects();
        self::assertStringEndsWith('/console/connexion', (string) $this->client->getResponse()->headers->get('Location'), 'un client n’entre pas dans la console');
    }

    public function testUneAdresseExterieureNeSertJamaisDeRetour(): void
    {
        foreach (['https://pirate.test', '//pirate.test', '/console', "/mes-demandes\n", '/mes-demandes/../console'] as $x) {
            self::assertSame('/mes-demandes', \App\Client\Entree::chemin($x), $x);
        }
    }

    public function testCodeRefuseOuSitePanne(): void
    {
        foreach ([404 => 'expiré', 500 => 'ne répond pas'] as $statut => $dit) {
            $this->client->request('GET', '/entrer');
            $etat = substr((string) $this->client->getResponse()->headers->get('Location'), -32);
            $this->portail = static fn () => new MockResponse('{"erreur":"x"}', ['http_code' => $statut]);
            $this->client->request('GET', '/entree?code=abc&etat='.$etat);
            self::assertStringContainsString($dit, $this->client->followRedirect()->text());
        }
    }

    public function testChacunNeVoitQueSesDemandesEtJamaisLesNotes(): void
    {
        [$a, $b] = [self::demande('aide'), self::demande('ticket')];
        $a['client']['ref'] = 'compte-1';
        $b['client']['ref'] = 'compte-2'; // même adresse e-mail, autre compte
        $this->ranger($a, $b);
        $d = $this->em()->getRepository(Dossier::class)->findOneBy(['ref' => $a['ref']]);
        $this->em()->persist(new Note($d, 'Camille', 'client difficile'));
        $this->em()->flush();
        $this->entrer('compte-1');

        self::assertCount(1, $this->client->request('GET', '/mes-demandes')->filter('.suivi li'));
        $page = $this->client->request('GET', '/mes-demandes/aide/'.$a['ref']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<b>rien</b> ne part', $page->filter('.messages')->text(), 'le HTML du message est montré, pas exécuté');
        self::assertStringNotContainsString('difficile', $page->text());
        foreach (['GET', 'POST'] as $m) {
            $this->client->request($m, '/mes-demandes/ticket/'.$b['ref']);
            self::assertResponseStatusCodeSame(404);
        }
        self::assertCount(0, $this->ecrits());
    }

    public function testNouvelleDemandePuisReponse(): void
    {
        $this->entrer('compte-1');
        $ref = (string) Uuid::v4();
        $this->portail = static function (string $m, string $u, array $x) use ($ref): array {
            if ('GET' === $m) {
                return self::CHOIX;
            }
            $l = [['ref' => $ref, 'cle' => null, 'auteur' => 'client', 'nom' => 'Garage Martin', 'contenu' => 'Le site est blanc depuis ce matin.', 'le' => '2026-12-28T09:00:00+01:00']];
            if (str_contains($u, '/messages')) {
                $l[] = ['ref' => $x['cle'], 'cle' => $x['cle'], 'auteur' => 'client', 'nom' => 'Garage Martin', 'contenu' => $x['contenu'], 'le' => '2026-12-28T09:05:00+01:00'];
            }

            return ['dossier' => self::demande('aide', $ref, $l, ['client' => ['nom' => 'Garage Martin', 'courriel' => 'zoe@garage.test', 'ref' => 'compte-1']])];
        };
        $f = $this->client->request('GET', '/mes-demandes/nouvelle')->selectButton('Envoyer ma demande')->form();
        self::assertSame('aide:garage-martin', $f['pour']->getValue());
        $this->client->submit($f, ['contenu' => 'Le site est blanc depuis ce matin.']);
        self::assertResponseStatusCodeSame(422, 'sans sujet, pas de délai à annoncer');
        self::assertSelectorTextContains('.avis', 'sujet');
        self::assertCount(0, $this->ecrits());

        $f = $this->client->getCrawler()->selectButton('Envoyer ma demande')->form();
        self::assertSame('Le site est blanc depuis ce matin.', $f['contenu']->getValue(), 'le texte est gardé');
        $this->client->submit($f, ['sujet' => 'panne']);
        self::assertResponseRedirects('/mes-demandes/aide/'.$ref.'#fin');
        $x = $this->ecrits()[0]['corps'];
        self::assertSame(['aide', 'garage-martin', 'panne', null], [$x['source'], $x['cible'], $x['sujet'], $x['fichier']]);
        self::assertStringEndsWith('/clients/compte-1/demandes', $this->ecrits()[0]['adresse']);

        $this->client->submit($this->client->followRedirect()->selectButton('Envoyer')->form(), ['contenu' => 'C’est revenu, merci à vous.']);
        self::assertResponseRedirects();
        self::assertStringContainsString('C’est revenu', $this->client->followRedirect()->filter('.messages')->text());
    }

    public function testUnFichierPartAvecUnProjetSeulement(): void
    {
        $this->entrer('compte-1');
        $d = self::demande('ticket', null, [], ['client' => ['nom' => 'Zoé', 'courriel' => 'zoe@garage.test', 'ref' => 'compte-1']]);
        $this->portail = static fn (string $m) => 'GET' === $m ? self::CHOIX : ['dossier' => $d];
        $chemin = tempnam(sys_get_temp_dir(), 'sup');
        file_put_contents($chemin, 'mon plan');
        $envoi = function (string $pour) use ($chemin): void {
            $f = $this->client->request('GET', '/mes-demandes/nouvelle')->selectButton('Envoyer ma demande')->form();
            $v = ['pour' => $pour, 'sujet' => 'texte', 'contenu' => 'Voici le plan du menu.'] + $f->getPhpValues();
            $this->client->request('POST', '/mes-demandes/nouvelle', $v, ['fichier' => new UploadedFile($chemin, 'plan.txt', null, null, true)]);
        };
        $envoi('aide:garage-martin');
        self::assertResponseStatusCodeSame(422);
        $envoi('ticket:un-autre-projet');
        self::assertResponseStatusCodeSame(422, 'un projet qui n’est pas le sien');
        $envoi('ticket:'.self::CHOIX['projets'][0]['cle']);
        self::assertResponseRedirects('/mes-demandes/ticket/'.$d['ref'].'#fin');
        self::assertSame(['nom' => 'plan.txt', 'donnees' => base64_encode('mon plan')], $this->ecrits()[0]['corps']['fichier']);
        @unlink($chemin);
    }

    public function testUnePanneNePerdPasLeTexte(): void
    {
        $a = self::demande('aide');
        $a['client']['ref'] = 'compte-1';
        $this->ranger($a);
        $this->entrer('compte-1');
        $this->portail = static fn () => new MockResponse('', ['http_code' => 502]);
        $f = $this->client->request('GET', '/mes-demandes/aide/'.$a['ref'])->selectButton('Envoyer')->form();
        $cle = $f['cle']->getValue();
        $this->client->submit($f, ['contenu' => 'Un long message à ne pas perdre.']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.erreur', 'ne répond pas');
        $f = $this->client->getCrawler()->selectButton('Envoyer')->form();
        self::assertSame(['Un long message à ne pas perdre.', $cle], [$f['contenu']->getValue(), $f['cle']->getValue()], 'même clé : pas de doublon au second essai');
        $this->client->request('GET', '/mes-demandes/nouvelle');
        self::assertResponseStatusCodeSame(503);
    }

    public function testSortirFermeLEspaceSansToucherALaConsole(): void
    {
        $this->entrer('compte-1');
        $this->client->submit($this->client->request('GET', '/mes-demandes')->selectButton('Me déconnecter')->form());
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/mes-demandes');
        self::assertResponseRedirects('/entrer?vers=/mes-demandes');
    }

    private function entrer(string $ref): void
    {
        $avant = $this->portail;
        $this->client->request('GET', '/entrer');
        $etat = substr((string) $this->client->getResponse()->headers->get('Location'), -32);
        $this->portail = static fn () => ['client' => ['ref' => $ref, 'nom' => 'Zoé Martin', 'courriel' => 'zoe@garage.test']];
        $this->client->request('GET', '/entree?code=abc&etat='.$etat);
        self::assertResponseRedirects('/mes-demandes');
        $this->portail = $avant;
        $this->appels = [];
    }

    private function ranger(array ...$d): void
    {
        foreach ($d as $x) {
            self::assertTrue(static::getContainer()->get(Synchro::class)->inscrire($x));
        }
    }

    /** @return list<array{methode: string, adresse: string, corps: array<string, mixed>, entetes: list<string>}> */
    private function ecrits(): array
    {
        return array_values(array_filter($this->appels, static fn ($a) => 'POST' === $a['methode']));
    }
}
