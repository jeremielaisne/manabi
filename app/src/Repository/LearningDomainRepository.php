<?php

namespace App\Repository;

use App\Entity\LearningDomain;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LearningDomain>
 */
class LearningDomainRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LearningDomain::class);
    }

    /** @return list<LearningDomain> */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('domain')
            ->leftJoin('domain.subjects', 'subject')
            ->addSelect('subject')
            ->orderBy('domain.name', 'ASC')
            ->addOrderBy('domain.id', 'ASC')
            ->addOrderBy('subject.name', 'ASC')
            ->addOrderBy('subject.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    //    /**
    //     * @return LearningDomain[] Returns an array of LearningDomain objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('l')
    //            ->andWhere('l.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('l.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?LearningDomain
    //    {
    //        return $this->createQueryBuilder('l')
    //            ->andWhere('l.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
