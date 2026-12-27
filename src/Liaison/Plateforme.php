<?php

declare(strict_types=1);

namespace App\Liaison;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;

/**
 * L'état d'axishumain.fr vu d'ici : contrôles, sites, incidents, tâches.
 *
 * On garde la dernière réponse reçue. Si axishumain.fr ne répond plus, c'est
 * justement là qu'on a besoin de savoir où il en était, et depuis quand.
 */
class Plateforme
{
    private const CLE = 'plateforme_etat';
    private const PERIODE = '-10 minutes';
    private const ATTENDU = ['le', 'controles', 'sites', 'sitesLe', 'vitesse', 'incidents', 'agents', 'attente'];

    public function __construct(private readonly Portail $portail, private readonly CacheItemPoolInterface $cache, private readonly LoggerInterface $logger)
    {
    }

    /** @return array{etat: ?array<string, mixed>, luLe: ?\DateTimeImmutable, erreur: ?string} */
    public function vue(): array
    {
        $x = $this->cache->getItem(self::CLE);

        return $x->isHit() ? $x->get() : ['etat' => null, 'luLe' => null, 'erreur' => null];
    }

    /** Ce qui demande une action, pour le menu. */
    public function alertes(): int
    {
        return \count(array_filter($this->vue()['etat']['controles'] ?? [], static fn (array $c) => 'ko' === $c['etat']));
    }

    /** Pour la tâche planifiée : inutile de tout recontrôler toutes les cinq minutes. */
    public function rafraichirSiBesoin(): void
    {
        $v = $this->vue();
        if (null === $v['luLe'] || null !== $v['erreur'] || $v['luLe'] < new \DateTimeImmutable(self::PERIODE)) {
            $this->rafraichir();
        }
    }

    /** Une panne en face n'arrête jamais le support : elle s'affiche. */
    public function rafraichir(): bool
    {
        try {
            $this->garder($this->portail->plateforme());

            return true;
        } catch (Refus $e) {
            $this->logger->warning('Plateforme : '.$e->getMessage(), ['exception' => $e]);
            $this->ecrire(['erreur' => 404 === $e->statut ? 'axishumain.fr n’a pas encore la version qui donne cet état.' : $e->getMessage()] + $this->vue());

            return false;
        }
    }

    /** @return string ce qu'axishumain.fr dit avoir fait */
    public function faire(string $geste, string $agent): string
    {
        return $this->suite($this->portail->geste($geste, $agent));
    }

    public function pause(string $tache, bool $pause, string $agent): string
    {
        return $this->suite($this->portail->tache($tache, $pause, $agent));
    }

    /** @param array<string, mixed> $x */
    private function suite(array $x): string
    {
        $this->garder($x['etat'] ?? []);

        return (string) ($x['dit'] ?? 'C’est fait.');
    }

    /** @param array<string, mixed> $etat */
    private function garder(array $etat): void
    {
        if ([] !== array_diff(self::ATTENDU, array_keys($etat))) {
            throw new Refus('axishumain.fr envoie un état incomplet : les deux sites ne sont plus à la même version.');
        }
        // Une adresse affichée en lien vient toujours d'un site en https.
        array_walk_recursive($etat, static function (mixed &$v, string|int $k): void {
            if (\in_array($k, ['le', 'depuis', 'sitesLe'], true) && \is_string($v)) {
                $v = new \DateTimeImmutable($v);
            } elseif (\in_array($k, ['lien', 'adresse'], true) && !str_starts_with((string) $v, 'https://')) {
                $v = null;
            }
        });
        $this->ecrire(['etat' => $etat, 'luLe' => new \DateTimeImmutable(), 'erreur' => null]);
    }

    /** @param array<string, mixed> $x */
    private function ecrire(array $x): void
    {
        $this->cache->save($this->cache->getItem(self::CLE)->set($x)->expiresAfter(30 * 86400));
    }
}
