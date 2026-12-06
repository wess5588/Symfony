<?php

namespace App\Repository;

use App\Entity\Praticien;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Praticien>
 */
class PraticienRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Praticien::class);
    }

    /**
     * Recherche sécurisée des praticiens par nom/prénom et spécialité.
     *
     * @return Praticien[]
     */
    public function search(?string $query, ?string $specialite): array
    {
        $qb = $this->createQueryBuilder('p')
            ->orderBy('p.nom', 'ASC')
            ->addOrderBy('p.prenom', 'ASC');

        if ($query !== null && trim($query) !== '') {
            $escaped = addcslashes(mb_strtolower(trim($query)), '%_');
            $qb->andWhere('LOWER(p.nom) LIKE :q OR LOWER(p.prenom) LIKE :q')
                ->setParameter('q', '%'.$escaped.'%');
        }

        if ($specialite !== null && trim($specialite) !== '') {
            $qb->andWhere('p.specialite = :specialite')
                ->setParameter('specialite', trim($specialite));
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return string[]
     */
    public function findDistinctSpecialites(): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('DISTINCT p.specialite AS specialite')
            ->andWhere('p.specialite IS NOT NULL')
            ->orderBy('p.specialite', 'ASC')
            ->getQuery()
            ->getScalarResult();

        return array_values(array_filter(array_column($rows, 'specialite')));
    }

//    /**
//     * @return Praticien[] Returns an array of Praticien objects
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

//    public function findOneBySomeField($value): ?Praticien
//    {
//        return $this->createQueryBuilder('p')
//            ->andWhere('p.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
