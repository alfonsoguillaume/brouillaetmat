<?php

namespace App\Repository;

use App\Entity\Partie;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Partie>
 */
class PartieRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Partie::class);
    }

    // Partie active d'un utilisateur (en_attente/en_cours/terminee pas encore fermée/refusee).
    // Règle: une seule partie active par membre.
    public function partieActivePour(Utilisateur $utilisateur): ?Partie
    {
        return $this->createQueryBuilder('p')
            ->where('(p.joueur_blanc_id = :u OR p.joueur_noir_id = :u)')
            ->andWhere('p.statut IN (:statuts)')
            // une partie terminée que j'ai déjà fermée ne m'est plus montrée
            ->andWhere('NOT (p.statut = :fin AND ((p.joueur_blanc_id = :u AND p.fermee_par_blanc = true) OR (p.joueur_noir_id = :u AND p.fermee_par_noir = true)))')
            ->setParameter('fin', 'terminee')
            ->setParameter('u', $utilisateur)
            ->setParameter('statuts', ['en_attente', 'en_cours', 'terminee', 'refusee'])
            ->getQuery()
            ->getOneOrNullResult();
    }

    //    /**
    //     * @return Partie[] Returns an array of Partie objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('p.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Partie
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
