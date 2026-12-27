<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Dossier;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Dossier> */
final class DossierRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 30;

    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Dossier::class);
    }

    /** @return Paginator<Dossier> */
    public function boite(string $etat, ?string $source, string $cherche, int $page): Paginator
    {
        $q = $this->createQueryBuilder('d');
        if ('' === $cherche) {
            $q->andWhere('d.etat = :etat')->setParameter('etat', $etat);
        } else {
            // On cherche dans tous les états : on ne sait pas toujours où la demande est rangée.
            $q->andWhere('d.clientNom LIKE :c OR d.clientCourriel LIKE :c OR d.objet LIKE :c OR d.projet LIKE :c OR EXISTS (SELECT 1 FROM App\Entity\Message m WHERE m.dossier = d AND m.contenu LIKE :c)')
                ->setParameter('c', '%'.addcslashes($cherche, '%_\\').'%');
        }
        if (null !== $source) {
            $q->andWhere('d.source = :source')->setParameter('source', $source);
        }
        if (Dossier::A_TRAITER === $etat && '' === $cherche) {
            // Le client qui attend depuis le plus longtemps passe devant, l'urgence avant tout.
            $q->orderBy("CASE WHEN d.priorite IN ('urgente', 'haute', 'urgent') THEN 0 ELSE 1 END", 'ASC')->addOrderBy('d.dernierLe', 'ASC');
        } else {
            $q->orderBy('d.dernierLe', 'DESC');
        }

        return new Paginator($q->addOrderBy('d.id', 'ASC')->setFirstResult(($page - 1) * self::PAR_PAGE)->setMaxResults(self::PAR_PAGE), false);
    }

    /** @return list<Dossier> */
    public function duClient(string $ref): array
    {
        return $this->createQueryBuilder('d')->where('d.clientRef = :r')->setParameter('r', $ref)->orderBy('d.dernierLe', 'DESC')->addOrderBy('d.id', 'DESC')->setMaxResults(200)->getQuery()->getResult();
    }

    /** @return array<string, int> */
    public function compter(): array
    {
        $n = array_fill_keys(array_keys(Dossier::ETATS), 0);
        foreach ($this->createQueryBuilder('d')->select('d.etat, COUNT(d.id) AS n')->groupBy('d.etat')->getQuery()->getArrayResult() as $l) {
            $n[$l['etat']] = (int) $l['n'];
        }

        return $n;
    }

    /** @return list<Dossier> les autres demandes de la même personne */
    public function duMemeClient(Dossier $d): array
    {
        return null === $d->clientCourriel ? [] : $this->createQueryBuilder('d')->where('d.clientCourriel = :c AND d.id != :id')
            ->setParameter('c', $d->clientCourriel)->setParameter('id', $d->getId())->orderBy('d.dernierLe', 'DESC')->setMaxResults(8)->getQuery()->getResult();
    }
}
