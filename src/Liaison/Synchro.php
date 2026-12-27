<?php

declare(strict_types=1);

namespace App\Liaison;

use App\Entity\Dossier;
use App\Entity\Envoi;
use App\Entity\Message;
use App\Entity\Suivi;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Garde la copie du support au même niveau qu'axishumain.fr.
 *
 * C'est toujours le support qui vient lire. axishumain.fr se contente de lui
 * faire signe quand il y a du nouveau ; si le signe se perd, la tâche planifiée
 * rattrape. Une fois par jour, on relit tout : c'est ce qui efface ici une
 * demande effacée là-bas, même si le signe et le carnet l'avaient manquée.
 */
class Synchro
{
    private const TOURS = 200;
    private const RELECTURE = '-20 hours';

    public function __construct(
        private readonly Portail $portail,
        private readonly EntityManagerInterface $em,
        private readonly LockFactory $verrous,
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function suivi(): Suivi
    {
        if (null === $s = $this->em->find(Suivi::class, 1)) {
            $this->em->persist($s = new Suivi());
            $this->em->flush();
        }

        return $s;
    }

    /**
     * Relève ce qui a changé. Deux relèves en même temps feraient deux fois le
     * travail : la seconde laisse un mot à la première, qui refait un tour.
     */
    public function relever(bool $complet = false): bool
    {
        $mot = $this->cache->getItem('liaison_a_relever');
        $this->cache->save($mot->set($complet ? 'complet' : 'simple')->expiresAfter(3600));
        $verrou = $this->verrous->createLock('liaison-releve', 600);
        if (!$verrou->acquire()) {
            return true;
        }
        $suivi = $this->suivi();
        try {
            for ($n = 0; $n < 5 && ($mot = $this->cache->getItem('liaison_a_relever'))->isHit(); ++$n) {
                $this->cache->deleteItem('liaison_a_relever');
                if ('complet' === $mot->get() || null === $suivi->completLe || $suivi->completLe < new \DateTimeImmutable(self::RELECTURE)) {
                    $this->toutRelire();
                } else {
                    $this->lireLaSuite();
                }
                $suivi = $this->suivi();
            }
            $suivi->luLe = new \DateTimeImmutable();
            $suivi->erreur = $suivi->erreurLe = null;
            $this->em->flush();

            return true;
        } catch (Refus $e) {
            $this->logger->warning('Liaison : '.$e->getMessage(), ['exception' => $e]);
            $suivi = $this->suivi();
            $suivi->erreur = mb_substr($e->getMessage(), 0, 255);
            $suivi->erreurLe = new \DateTimeImmutable();
            $this->em->flush();

            return false;
        } finally {
            $verrou->release();
        }
    }

    /**
     * Range tout de suite ce que le client vient d'écrire, sans attendre la relève.
     *
     * Une relève est peut-être déjà en train de lire la même demande : on lui
     * laisse trois secondes, puis on la laisse s'en charger.
     *
     * @param array<string, mixed> $x
     */
    public function inscrire(array $x): bool
    {
        $verrou = $this->verrous->createLock('liaison-releve', 60);
        for ($n = 0; !$verrou->acquire(); ++$n) {
            if ($n >= 15) {
                return false;
            }
            usleep(200000);
        }
        try {
            $this->em->clear(); // la relève a pu écrire pendant qu'on attendait
            $this->ranger($x);

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Demande bien reçue par axishumain.fr, pas encore copiée ici : '.$e->getMessage(), ['exception' => $e]);

            return false;
        } finally {
            $verrou->release();
        }
    }

    /** Fait partir ce qui attend. Dans un dossier, l'ordre est gardé : une réponse coincée retient les suivantes. */
    public function envoyer(?Dossier $seulement = null, int $max = 50): void
    {
        $q = $this->em->createQueryBuilder()->select('e')->from(Envoi::class, 'e')->orderBy('e.id', 'ASC')->setMaxResults($max);
        if (null !== $seulement) {
            $q->where('e.dossier = :d')->setParameter('d', $seulement);
        }
        $retenus = [];
        foreach ($q->getQuery()->getResult() as $e) {
            $dossier = $e->dossier;
            $id = $dossier->getId();
            if (isset($retenus[$id])) {
                continue;
            }
            if ($e->bloque || $e->prochainLe > new \DateTimeImmutable()) {
                $retenus[$id] = true;
                continue;
            }
            try {
                $x = $this->portail->envoyer($e);
                $dossier->envois->removeElement($e);
                $this->ranger($x);
            } catch (Refus $r) {
                $retenus[$id] = true;
                if (404 === $r->statut && str_contains($r->getMessage(), 'dossier supprimé')) {
                    $this->em->remove($dossier);
                } else {
                    $e->echoue($r->getMessage(), $r->definitif());
                }
            }
            $this->em->flush();
        }
    }

    private function lireLaSuite(): void
    {
        $suivi = $this->suivi();
        for ($n = 0; $n < self::TOURS; ++$n) {
            $x = $this->portail->changements($suivi->curseur);
            if ($x['toutRelire']) {
                $this->toutRelire();

                return;
            }
            foreach ($x['dossiers'] as $d) {
                $this->ranger($d);
            }
            foreach ($x['supprimes'] as $s) {
                if (null !== $d = $this->trouver($s['source'], $s['ref'])) {
                    $this->em->remove($d);
                }
            }
            $suivi->curseur = $x['curseur'];
            $this->em->flush();
            if (!$x['suite']) {
                return;
            }
        }
    }

    private function toutRelire(): void
    {
        $depart = null;
        $stable = true;
        $vus = [];
        foreach (array_keys(Dossier::SOURCES) as $source) {
            for ($page = 1; $page <= self::TOURS; ++$page) {
                $x = $this->portail->inventaire($source, $page);
                $depart ??= $x['curseur'];
                $stable = $stable && $depart === $x['curseur'];
                foreach ($x['dossiers'] as $d) {
                    $this->ranger($d);
                    $vus[$d['source'].$d['ref']] = true;
                }
                $this->em->flush();
                $this->em->clear();
                if (!$x['suite']) {
                    break;
                }
            }
        }
        // Une demande effacée pendant la lecture décale les pages : une autre
        // peut alors manquer à l'appel sans avoir disparu. Et un inventaire
        // vide ressemble plus à une mauvaise adresse qu'à un grand ménage.
        // Dans les deux cas on n'efface rien, on recommencera.
        $ici = $this->em->createQueryBuilder()->select('d.id, d.source, d.ref')->from(Dossier::class, 'd')->getQuery()->getArrayResult();
        if ([] === $vus && \count($ici) > 1) {
            throw new Refus('L’inventaire d’axishumain.fr est vide alors que le support a des demandes. Rien n’a été effacé, vérifiez LIAISON_URL.');
        }
        if ($stable) {
            foreach ($ici as $l) {
                if (!isset($vus[$l['source'].$l['ref']]) && null !== $d = $this->em->find(Dossier::class, $l['id'])) {
                    $this->em->remove($d);
                }
            }
        }
        $suivi = $this->suivi();
        $suivi->curseur = (int) $depart;
        if ($stable) {
            $suivi->completLe = new \DateTimeImmutable();
        }
        $this->em->flush();
    }

    private function trouver(string $source, string $ref): ?Dossier
    {
        return $this->em->getRepository(Dossier::class)->findOneBy(['source' => $source, 'ref' => $ref]);
    }

    /** @param array<string, mixed> $x */
    private function ranger(array $x): void
    {
        if (!isset(Dossier::SOURCES[$x['source']], Dossier::ETATS[$x['etat']])) {
            throw new Refus('axishumain.fr envoie une demande d’un genre inconnu : les deux sites ne sont plus à la même version.');
        }
        if (null === $d = $this->trouver($x['source'], $x['ref'])) {
            $this->em->persist($d = new Dossier($x['source'], $x['ref']));
        }
        $d->objet = $this->court($x['objet'] ?: 'Sans objet');
        $d->projet = $x['projet'] ? $this->court($x['projet']) : null;
        $d->etat = $x['etat'];
        $d->priorite = mb_strtolower(mb_substr((string) $x['priorite'], 0, 40));
        $d->clientNom = $this->court($x['client']['nom'] ?: 'Client');
        $d->clientCourriel = $x['client']['courriel'] ? mb_strtolower($x['client']['courriel']) : null;
        $d->clientRef = $x['client']['ref'] ?? null;
        $d->creeLe = $this->date($x['creeLe']) ?? $d->creeLe;
        $d->echeance = $this->date($x['echeance']);
        $d->dernierLe = $d->creeLe;
        $refs = [];
        foreach ($x['messages'] as $rang => $l) {
            $m = $d->messages->get($l['ref']);
            if (null === $m) {
                $d->messages->set($l['ref'], $m = new Message($d, $l['ref']));
            }
            $m->auteur = 'support' === $l['auteur'] ? 'support' : 'client';
            $m->nom = $this->court((string) $l['nom']);
            $m->contenu = (string) $l['contenu'];
            $m->le = $this->date($l['le']);
            $m->rang = $rang;
            $d->dernierLe = max($d->dernierLe, $m->le ?? $d->dernierLe);
            $refs[$l['ref']] = true;
        }
        foreach ($d->messages as $ref => $m) {
            if (!isset($refs[$m->ref])) {
                $d->messages->remove($ref);
            }
        }
        $this->em->flush();
    }

    private function court(string $x): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $x)), 0, 200);
    }

    private function date(?string $x): ?\DateTimeImmutable
    {
        return null === $x ? null : (new \DateTimeImmutable($x))->setTimezone(new \DateTimeZone('UTC'));
    }
}
