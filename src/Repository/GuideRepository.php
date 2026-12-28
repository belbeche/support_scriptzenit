<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Guide;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Guide> */
final class GuideRepository extends ServiceEntityRepository
{
    /** Mots trop courants pour trier quoi que ce soit. */
    private const VIDES = ['les', 'des', 'une', 'mon', 'mes', 'est', 'pas', 'plus', 'que', 'qui', 'sur', 'pour', 'dans', 'avec', 'comment', 'site', 'je', 'ne', 'le', 'la', 'de', 'du', 'un', 'et', 'en', 'ma', 'au', 'ce'];

    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Guide::class);
    }

    /** @return list<Guide> les guides publiés, le plus proche de la question en premier */
    public function chercher(string $question): array
    {
        $mots = array_values(array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(mb_substr($question, 0, 120)), -1, \PREG_SPLIT_NO_EMPTY) ?: []));
        $utiles = array_values(array_filter($mots, static fn (string $m) => mb_strlen($m) > 1 && !\in_array($m, self::VIDES, true)));
        $mots = \array_slice($utiles ?: $mots, 0, 6);
        if ([] === $mots) {
            return [];
        }
        $q = $this->createQueryBuilder('g')->addSelect('t')->join('g.theme', 't')->where('g.publie = true');
        $score = $filtre = [];
        foreach ($mots as $i => $mot) {
            // « photos » doit trouver « photo ».
            $racine = mb_strlen($mot) > 4 ? rtrim($mot, 'sx') : $mot;
            $q->setParameter('m'.$i, '%'.addcslashes($racine, '%_\\').'%');
            $score[] = "(CASE WHEN g.titre LIKE :m$i THEN 5 ELSE 0 END) + (CASE WHEN t.titre LIKE :m$i THEN 4 ELSE 0 END) + (CASE WHEN g.resume LIKE :m$i THEN 3 ELSE 0 END) + (CASE WHEN g.contenu LIKE :m$i THEN 1 ELSE 0 END)";
            $filtre[] = "g.titre LIKE :m$i OR t.titre LIKE :m$i OR g.resume LIKE :m$i OR g.contenu LIKE :m$i";
        }

        return $q->andWhere('('.implode(' OR ', $filtre).')')
            ->addSelect('('.implode(' + ', $score).') AS HIDDEN score')
            ->orderBy('score', 'DESC')->addOrderBy('g.titre', 'ASC')->setMaxResults(12)
            ->getQuery()->getResult();
    }
}
