<?php

namespace App\Repository;

use App\Entity\Course;
use App\Entity\Lesson;
use App\Entity\Subject;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Lesson>
 */
class LessonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Lesson::class);
    }

    /** @return list<Lesson> */
    public function findAllOrdered(): array
    {
        return $this->findBy([], ['position' => 'ASC', 'title' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<Lesson> */
    public function findOrderedForCourse(Course $course): array
    {
        return $this->findBy(['course' => $course], ['position' => 'ASC', 'title' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<Lesson> */
    public function findOrderedForSubject(Subject $subject): array
    {
        return $this->createQueryBuilder('lesson')
            ->innerJoin('lesson.course', 'course')
            ->addSelect('course')
            ->andWhere('course.subject = :subject')
            ->setParameter('subject', $subject)
            ->orderBy('course.position', 'ASC')
            ->addOrderBy('course.title', 'ASC')
            ->addOrderBy('course.id', 'ASC')
            ->addOrderBy('lesson.position', 'ASC')
            ->addOrderBy('lesson.title', 'ASC')
            ->addOrderBy('lesson.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    //    /**
    //     * @return Lesson[] Returns an array of Lesson objects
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

    //    public function findOneBySomeField($value): ?Lesson
    //    {
    //        return $this->createQueryBuilder('l')
    //            ->andWhere('l.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
