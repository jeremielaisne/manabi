<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Course;
use App\Entity\Exercise;
use App\Entity\LearningDomain;
use App\Entity\Lesson;
use App\Entity\Subject;
use PHPUnit\Framework\TestCase;

class EntityRelationshipTest extends TestCase
{
    public function testLearningDomainAndSubjectRelationship(): void
    {
        $domain = new LearningDomain();
        $subject = new Subject();

        $domain->addSubject($subject);

        self::assertSame($domain, $subject->getLearningDomain());
        self::assertTrue($domain->getSubjects()->contains($subject));
    }

    public function testSubjectCanChangeLearningDomain(): void
    {
        $firstDomain = new LearningDomain();
        $secondDomain = new LearningDomain();
        $subject = new Subject();

        $subject->setLearningDomain($firstDomain);
        $subject->setLearningDomain($secondDomain);
        $subject->setLearningDomain($secondDomain);

        self::assertFalse($firstDomain->getSubjects()->contains($subject));
        self::assertTrue($secondDomain->getSubjects()->contains($subject));
        self::assertSame($secondDomain, $subject->getLearningDomain());
        self::assertCount(1, $secondDomain->getSubjects());
    }

    public function testSubjectAndCourseRelationship(): void
    {
        $subject = new Subject();
        $course = new Course();

        $subject->addCourse($course);

        self::assertSame($subject, $course->getSubject());
        self::assertTrue($subject->getCourses()->contains($course));
    }

    public function testCourseCanChangeSubject(): void
    {
        $firstSubject = new Subject();
        $secondSubject = new Subject();
        $course = new Course();

        $course->setSubject($firstSubject);
        $course->setSubject($secondSubject);
        $course->setSubject($secondSubject);

        self::assertFalse($firstSubject->getCourses()->contains($course));
        self::assertTrue($secondSubject->getCourses()->contains($course));
        self::assertSame($secondSubject, $course->getSubject());
        self::assertCount(1, $secondSubject->getCourses());
    }

    public function testCourseAndLessonRelationship(): void
    {
        $course = new Course();
        $lesson = new Lesson();

        $course->addLesson($lesson);

        self::assertSame($course, $lesson->getCourse());
        self::assertTrue($course->getLessons()->contains($lesson));
    }

    public function testLessonCanChangeCourse(): void
    {
        $firstCourse = new Course();
        $secondCourse = new Course();
        $lesson = new Lesson();

        $lesson->setCourse($firstCourse);
        $lesson->setCourse($secondCourse);
        $lesson->setCourse($secondCourse);

        self::assertFalse($firstCourse->getLessons()->contains($lesson));
        self::assertTrue($secondCourse->getLessons()->contains($lesson));
        self::assertSame($secondCourse, $lesson->getCourse());
        self::assertCount(1, $secondCourse->getLessons());
    }

    public function testLessonAndExerciseRelationship(): void
    {
        $lesson = new Lesson();
        $exercise = new Exercise();

        $lesson->addExercise($exercise);

        self::assertSame($lesson, $exercise->getLesson());
        self::assertTrue($lesson->getExercises()->contains($exercise));
    }

    public function testExerciseCanChangeLesson(): void
    {
        $firstLesson = new Lesson();
        $secondLesson = new Lesson();
        $exercise = new Exercise();

        $exercise->setLesson($firstLesson);
        $exercise->setLesson($secondLesson);
        $exercise->setLesson($secondLesson);

        self::assertFalse($firstLesson->getExercises()->contains($exercise));
        self::assertTrue($secondLesson->getExercises()->contains($exercise));
        self::assertSame($secondLesson, $exercise->getLesson());
        self::assertCount(1, $secondLesson->getExercises());
    }
}
