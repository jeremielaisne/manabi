<?php

namespace App\Tests\Form;

use App\Entity\Course;
use App\Entity\Exercise;
use App\Entity\LearningDomain;
use App\Entity\Lesson;
use App\Entity\Subject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class EntityValidationTest extends TestCase
{
    public function testRequiredMappedFieldsAreRejectedWhenMissing(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $cases = [
            [new Subject(), ['name', 'slug', 'isActive', 'learningDomain']],
            [new Course(), ['title', 'slug', 'position', 'subject']],
            [new Lesson(), ['title', 'slug', 'position', 'course']],
            [new Exercise(), ['title', 'type', 'position', 'lesson']],
        ];

        foreach ($cases as [$entity, $expectedPaths]) {
            $paths = [];
            foreach ($validator->validate($entity) as $violation) {
                $paths[] = $violation->getPropertyPath();
            }

            foreach ($expectedPaths as $expectedPath) {
                self::assertContains($expectedPath, $paths, $entity::class.' should reject missing '.$expectedPath);
            }
        }
    }

    public function testSubjectCreatedAtIsInitializedByTheApplication(): void
    {
        self::assertInstanceOf(\DateTimeImmutable::class, (new Subject())->getCreatedAt());
    }

    public function testBlankStringsAreRejectedForFieldsMarkedNotBlank(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $cases = [
            [(new LearningDomain())->setName(''), 'name'],
            [(new LearningDomain())->setSlug(''), 'slug'],
            [(new Subject())->setName(''), 'name'],
            [(new Subject())->setSlug(''), 'slug'],
            [(new Course())->setTitle(''), 'title'],
            [(new Course())->setSlug(''), 'slug'],
            [(new Lesson())->setTitle(''), 'title'],
            [(new Lesson())->setSlug(''), 'slug'],
            [(new Exercise())->setTitle(''), 'title'],
            [(new Exercise())->setType(''), 'type'],
        ];

        foreach ($cases as [$entity, $expectedPath]) {
            self::assertContains(
                $expectedPath,
                array_map(static fn ($violation) => $violation->getPropertyPath(), iterator_to_array($validator->validate($entity))),
                $entity::class.' should reject an empty '.$expectedPath
            );
        }
    }

    public function testNullableOptionalTextFieldsAcceptNull(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $cases = [
            [new Subject(), ['description', 'icon']],
            [new Course(), ['description']],
            [new Lesson(), ['content', 'introduction', 'examples', 'summary']],
            [new Exercise(), ['instruction', 'question', 'explanation']],
        ];

        foreach ($cases as [$entity, $optionalPaths]) {
            $paths = array_map(
                static fn ($violation) => $violation->getPropertyPath(),
                iterator_to_array($validator->validate($entity))
            );

            foreach ($optionalPaths as $optionalPath) {
                self::assertNotContains(
                    $optionalPath,
                    $paths,
                    $entity::class.' should allow null for optional '.$optionalPath
                );
            }
        }
    }

    public function testMappedLengthLimitsAreEnforced(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $subject = (new Subject())->setName(str_repeat('n', 101))->setSlug('subject')->setIsActive(true);
        $subject->setIcon(str_repeat('i', 51));
        $domain = (new LearningDomain())->setName('Domain')->setSlug('domain');
        $subject->setLearningDomain($domain);

        $course = (new Course())->setTitle(str_repeat('t', 151))->setSlug('course')->setPosition(1);
        $course->setSubject($subject);

        $lesson = (new Lesson())->setTitle('Lesson')->setSlug(str_repeat('s', 181))->setPosition(1);
        $lesson->setCourse($course);

        $exercise = (new Exercise())->setTitle('Exercise')->setType(str_repeat('x', 51))->setPosition(1);
        $exercise->setLesson($lesson);

        $violations = $validator->validate($subject);
        self::assertContains('name', array_map(static fn ($v) => $v->getPropertyPath(), iterator_to_array($violations)));
        self::assertContains('icon', array_map(static fn ($v) => $v->getPropertyPath(), iterator_to_array($violations)));
        self::assertContains('title', array_map(static fn ($v) => $v->getPropertyPath(), iterator_to_array($validator->validate($course))));
        self::assertContains('slug', array_map(static fn ($v) => $v->getPropertyPath(), iterator_to_array($validator->validate($lesson))));
        self::assertContains('type', array_map(static fn ($v) => $v->getPropertyPath(), iterator_to_array($validator->validate($exercise))));
    }
}
