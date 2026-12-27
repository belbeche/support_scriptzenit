<?php

declare(strict_types=1);

namespace App\Liaison;

use App\Entity\Envoi;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Tout ce que le support sait demander à axishumain.fr. */
class Portail
{
    private const RACINE = '/api/support/v1';

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly Signature $signature,
        #[Autowire('%env(LIAISON_URL)%')] private readonly string $adresse,
    ) {
    }

    public function relie(): bool
    {
        return $this->signature->active() && '' !== $this->adresse;
    }

    /** @return array{curseur: int, suite: bool, toutRelire: bool, dossiers: list<array<string, mixed>>, supprimes: list<array{source: string, ref: string}>} */
    public function changements(int $apres): array
    {
        return $this->appeler('GET', '/changements?apres='.$apres);
    }

    /** @return array{curseur: int, suite: bool, dossiers: list<array<string, mixed>>} */
    public function inventaire(string $source, int $page): array
    {
        return $this->appeler('GET', '/inventaire?source='.$source.'&page='.$page);
    }

    /** @return array<string, mixed> la demande telle qu'elle est après l'envoi */
    public function envoyer(Envoi $e): array
    {
        $d = $e->dossier;
        $chemin = '/dossiers/'.$d->source.'/'.$d->ref;

        return (Envoi::REPONSE === $e->type
            ? $this->appeler('POST', $chemin.'/reponses', ['cle' => $e->cle, 'contenu' => $e->contenu, 'agent' => $e->agent])
            : $this->appeler('POST', $chemin.'/etat', ['etat' => $e->contenu]))['dossier'];
    }

    /** @return array<string, mixed> contrôles, sites, incidents, tâches */
    public function plateforme(): array
    {
        return $this->appeler('GET', '/gestion');
    }

    /** @return array{dit: string, etat: array<string, mixed>} */
    public function geste(string $geste, string $agent): array
    {
        return $this->appeler('POST', '/gestion/'.$geste, ['agent' => $agent]);
    }

    /** @return array{dit: string, etat: array<string, mixed>} */
    public function tache(string $cle, bool $pause, string $agent): array
    {
        return $this->appeler('POST', '/gestion/taches/'.$cle, ['pause' => $pause, 'agent' => $agent]);
    }

    /**
     * @param array<string, string|bool>|null $donnees
     *
     * @return array<string, mixed>
     */
    private function appeler(string $methode, string $chemin, ?array $donnees = null): array
    {
        if (!$this->relie()) {
            throw new Refus('La liaison n’est pas réglée : LIAISON_URL et LIAISON_SECRET manquent.');
        }
        $base = rtrim($this->adresse, '/');
        $hote = (string) parse_url($base, \PHP_URL_HOST);
        if ('https' !== parse_url($base, \PHP_URL_SCHEME) && !\in_array($hote, ['localhost', '127.0.0.1'], true)) {
            throw new Refus('LIAISON_URL doit commencer par https:// : les demandes des clients ne voyagent pas en clair.');
        }
        $cible = parse_url($base, \PHP_URL_PATH).self::RACINE.$chemin;
        $corps = null === $donnees ? '' : json_encode($donnees, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        try {
            $r = $this->http->request($methode, $base.self::RACINE.$chemin, [
                'headers' => $this->signature->entetes($methode, $cible, $corps) + ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'User-Agent' => 'AxisHumain-Support/1'],
                'body' => $corps,
                // Vérifier tous les sites prend le temps du plus lent d'entre eux.
                'timeout' => str_starts_with($chemin, '/gestion') ? 25 : 8,
                'max_duration' => str_starts_with($chemin, '/gestion') ? 25 : 20,
                'max_redirects' => 0,
            ]);
            $statut = $r->getStatusCode();
            $texte = $r->getContent(false);
        } catch (ExceptionInterface $e) {
            throw new Refus('axishumain.fr ne répond pas.', 0, $e);
        }
        $x = json_decode($texte, true);
        if ($statut >= 300 || !\is_array($x)) {
            $dit = \is_array($x) && \is_string($x['erreur'] ?? null) ? $x['erreur'] : 'réponse inattendue';
            throw new Refus(\sprintf('axishumain.fr a répondu %d : %s.', $statut, $dit), $statut);
        }

        return $x;
    }
}
