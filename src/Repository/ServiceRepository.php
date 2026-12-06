<?php

namespace App\Repository;

use App\Entity\Service;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Service>
 */
class ServiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Service::class);
    }

    /**
     * Recherche sécurisée des services par mot-clé, prix maximum et durée maximum.
     *
     * @return Service[]
     */
    public function search(?string $query, ?float $maxPrix, ?int $maxDuree): array
    {
        $qb = $this->createQueryBuilder('s')
            ->orderBy('s.titre', 'ASC');

        if ($query !== null && trim($query) !== '') {
            $escaped = addcslashes(mb_strtolower(trim($query)), '%_');
            $qb->andWhere('LOWER(s.titre) LIKE :q OR LOWER(s.description) LIKE :q')
                ->setParameter('q', '%'.$escaped.'%');
        }

        if ($maxPrix !== null && $maxPrix >= 0) {
            $qb->andWhere('s.prix <= :maxPrix')
                ->setParameter('maxPrix', $maxPrix);
        }

        if ($maxDuree !== null && $maxDuree > 0) {
            $qb->andWhere('s.duree <= :maxDuree')
                ->setParameter('maxDuree', $maxDuree);
        }

        return $qb->getQuery()->getResult();
    }

//    /**
//     * @return Service[] Returns an array of Service objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('s')
//            ->andWhere('s.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('s.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Service
//    {
//        return $this->createQueryBuilder('s')
//            ->andWhere('s.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
