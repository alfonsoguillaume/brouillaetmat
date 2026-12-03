<?php

namespace App\Repository;

use App\Entity\Probleme;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Probleme>
 */
class ProblemeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Probleme::class);
    }

    // Un problème au hasard entre deux difficultés (min incluse, max exclue).
    // $exclureId : le problème qu'on vient de faire, pour ne pas le redonner.
    public function unAuHasard(int $min, int $max, ?int $exclureId = null): ?Probleme
    {
        $base = $this->createQueryBuilder('p')
            ->where('p.difficulte >= :min AND p.difficulte < :max')
            ->setParameter('min', $min)
            ->setParameter('max', $max);

        if ($exclureId !== null) {
            $base->andWhere('p.id != :exclu')->setParameter('exclu', $exclureId);
        }

        $total = (int) (clone $base)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
        if ($total === 0) {
            return null;
        }

        return $base
            ->setFirstResult(random_int(0, $total - 1))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
