<?php

namespace App\Tests\Repository;

use App\Entity\Course;
use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\Subject;
use App\Repository\CourseRepository;
use App\Repository\ExerciseRepository;
use App\Repository\LearningDomainRepository;
use App\Repository\LessonRepository;
use App\Repository\SubjectRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;

class RepositoryOrderingTest extends TestCase
{
    public function testLearningDomainsAndTheirSubjectsAreOrderedInOneQuery(): void
    {
        $query = $this->createMock(Query::class);
        $query->expects(self::once())->method('getResult')->willReturn([]);

        $builder = $this->createMock(QueryBuilder::class);
        $builder->expects(self::once())->method('leftJoin')->with('domain.subjects', 'subject')->willReturnSelf();
        $builder->expects(self::once())->method('addSelect')->with('subject')->willReturnSelf();
        $builder->expects(self::once())->method('orderBy')->with('domain.name', 'ASC')->willReturnSelf();
        $builder->expects(self::exactly(3))->method('addOrderBy')->willReturnMap([
            ['domain.id', 'ASC', $builder],
            ['subject.name', 'ASC', $builder],
            ['subject.id', 'ASC', $builder],
        ]);
        $builder->expects(self::once())->method('getQuery')->willReturn($query);

        $repository = $this->getMockBuilder(LearningDomainRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['createQueryBuilder'])
            ->getMock();
        $repository->expects(self::once())->method('createQueryBuilder')->with('domain')->willReturn($builder);

        self::assertSame([], $repository->findAllOrdered());
    }

    public function testSubjectsAreOrderedByNameAndId(): void
    {
        $repository = $this->orderedFindByMock(SubjectRepository::class, [], ['name' => 'ASC', 'id' => 'ASC']);

        self::assertSame([], $repository->findAllOrdered());
    }

    public function testCoursesAreOrderedByPositionAndId(): void
    {
        $subject = new Subject();
        $repository = $this->orderedFindByMock(CourseRepository::class, [], ['position' => 'ASC', 'id' => 'ASC']);

        self::assertSame([], $repository->findAllOrdered());
        $repository = $this->orderedFindByMock(CourseRepository::class, ['subject' => $subject], ['position' => 'ASC', 'id' => 'ASC']);

        self::assertSame([], $repository->findOrderedForSubject($subject));
    }

    public function testLessonsAreOrderedByPositionAndId(): void
    {
        $course = new Course();
        $repository = $this->orderedFindByMock(LessonRepository::class, [], ['position' => 'ASC', 'id' => 'ASC']);

        self::assertSame([], $repository->findAllOrdered());
        $repository = $this->orderedFindByMock(LessonRepository::class, ['course' => $course], ['position' => 'ASC', 'id' => 'ASC']);

        self::assertSame([], $repository->findOrderedForCourse($course));
    }

    public function testExercisesAreOrderedByPositionAndId(): void
    {
        $lesson = new Lesson();
        $repository = $this->orderedFindByMock(ExerciseRepository::class, [], ['position' => 'ASC', 'id' => 'ASC']);

        self::assertSame([], $repository->findAllOrdered());
        $repository = $this->orderedFindByMock(ExerciseRepository::class, ['lesson' => $lesson], ['position' => 'ASC', 'id' => 'ASC']);

        self::assertSame([], $repository->findOrderedForLesson($lesson));
    }

    /** @param class-string $repositoryClass */
    private function orderedFindByMock(string $repositoryClass, array $criteria, array $orderBy): object
    {
        $repository = $this->getMockBuilder($repositoryClass)
            ->disableOriginalConstructor()
            ->onlyMethods(['findBy'])
            ->getMock();
        $repository->expects(self::once())->method('findBy')->with($criteria, $orderBy)->willReturn([]);

        return $repository;
    }
}
