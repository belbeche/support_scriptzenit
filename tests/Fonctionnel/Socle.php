<?php

declare(strict_types=1);

namespace App\Tests\Fonctionnel;

use App\Entity\Agent;
use App\Liaison\Signature;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Uid\Uuid;

/** Une base neuve, un faux axishumain.fr, et de quoi fabriquer des demandes. */
abstract class Socle extends WebTestCase
{
    protected KernelBrowser $client;
    /** @var list<array{methode: string, adresse: string, corps: array<string, mixed>, entetes: list<string>}> */
    protected array $appels = [];
    /** @var callable(string, string, array<string, mixed>): (MockResponse|array<string, mixed>) */
    protected $portail;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = $this->em();
        $outil = new SchemaTool($em);
        $tables = $em->getMetadataFactory()->getAllMetadata();
        $outil->dropSchema($tables);
        $outil->createSchema($tables);
        static::getContainer()->get('cache.app')->clear();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->portail = static fn () => ['curseur' => 0, 'suite' => false, 'toutRelire' => false, 'dossiers' => [], 'supprimes' => []];
        static::getContainer()->set('http_client', new MockHttpClient(function (string $m, string $u, array $o): MockResponse {
            $corps = json_decode((string) ($o['body'] ?? ''), true) ?? [];
            $this->appels[] = ['methode' => $m, 'adresse' => $u, 'corps' => $corps, 'entetes' => $o['headers']];
            $r = ($this->portail)($m, $u, $corps);

            return $r instanceof MockResponse ? $r : new MockResponse(json_encode($r, \JSON_THROW_ON_ERROR));
        }));
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function connecter(string $nom = 'Camille'): Agent
    {
        $a = new Agent(strtolower($nom).'@axishumain.test', $nom);
        $a->setMotDePasse(static::getContainer()->get('security.user_password_hasher')->hashPassword($a, 'une phrase de passe'));
        $this->em()->persist($a);
        $this->em()->flush();
        $this->client->loginUser($a);

        return $a;
    }

    /**
     * @param list<array<string, mixed>> $messages
     *
     * @return array<string, mixed> une demande comme axishumain.fr les décrit
     */
    protected static function demande(string $source = 'ticket', ?string $ref = null, array $messages = [], array $plus = []): array
    {
        $ref ??= (string) Uuid::v4();

        return $plus + [
            'source' => $source, 'ref' => $ref, 'objet' => 'Le formulaire ne part pas', 'projet' => 'Garage Martin', 'etat' => 'a_traiter', 'priorite' => 'moyenne',
            'client' => ['nom' => 'Zoé Martin', 'courriel' => 'Zoe@garage.test'], 'creeLe' => '2026-12-20T10:00:00+01:00', 'echeance' => null,
            'messages' => $messages ?: [['ref' => $ref, 'cle' => null, 'auteur' => 'client', 'nom' => 'Zoé Martin', 'contenu' => 'Bonjour, <b>rien</b> ne part.', 'le' => '2026-12-20T10:00:00+01:00']],
        ];
    }

    /** @return array<string, string> les en-têtes signés, façon client de test */
    protected function signes(string $methode, string $cible, string $corps = ''): array
    {
        $h = [];
        foreach (static::getContainer()->get(Signature::class)->entetes($methode, $cible, $corps) as $k => $v) {
            $h['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
        }

        return $h;
    }
}
