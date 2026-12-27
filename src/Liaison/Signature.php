<?php

declare(strict_types=1);

namespace App\Liaison;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * La serrure entre le support et axishumain.fr.
 *
 * Le secret ne circule jamais : chaque appel est signé, daté et numéroté. Un
 * appel copié au passage est refusé après cinq minutes, et refusé tout de
 * suite s'il a déjà servi. Le même calcul existe à l'identique dans
 * portfolio_wee (App\Support\Signature) : on change les deux ensemble.
 */
final class Signature
{
    private const TOLERANCE = 300;
    private const LONGUEUR_MINIMALE = 32;

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        #[Autowire('%env(LIAISON_SECRET)%')] #[\SensitiveParameter] private readonly string $secret,
    ) {
    }

    /** Sans secret assez long, la liaison n'existe pas. */
    public function active(): bool
    {
        return \strlen($this->secret) >= self::LONGUEUR_MINIMALE;
    }

    /** @return array<string, string> */
    public function entetes(string $methode, string $cible, string $corps = ''): array
    {
        $heure = (string) time();
        $numero = bin2hex(random_bytes(16));

        return [
            'X-Axis-Heure' => $heure,
            'X-Axis-Numero' => $numero,
            'X-Axis-Signature' => $this->calculer($methode, $cible, $heure, $numero, $corps),
        ];
    }

    public function valide(Request $r): bool
    {
        $heure = (string) $r->headers->get('X-Axis-Heure', '');
        $numero = (string) $r->headers->get('X-Axis-Numero', '');
        if (!$this->active() || !ctype_digit($heure) || abs(time() - (int) $heure) > self::TOLERANCE || !preg_match('/^[a-f0-9]{32}$/', $numero)) {
            return false;
        }
        $attendue = $this->calculer($r->getMethod(), $r->getRequestUri(), $heure, $numero, $r->getContent());
        if (!hash_equals($attendue, (string) $r->headers->get('X-Axis-Signature', ''))) {
            return false;
        }
        $vu = $this->cache->getItem('liaison_numero_'.$numero);
        if ($vu->isHit()) {
            return false;
        }

        return $this->cache->save($vu->set(1)->expiresAfter(2 * self::TOLERANCE));
    }

    private function calculer(string $methode, string $cible, string $heure, string $numero, string $corps): string
    {
        return hash_hmac('sha256', implode("\n", [strtoupper($methode), $cible, $heure, $numero, hash('sha256', $corps)]), $this->secret);
    }
}
