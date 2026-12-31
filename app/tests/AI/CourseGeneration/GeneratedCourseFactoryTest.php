<?php

namespace App\Tests\AI\CourseGeneration;

use App\AI\CourseGeneration\GeneratedCourseFactory;
use App\AI\CourseGeneration\GenerationParameters;
use App\Entity\Course;
use App\Entity\Subject;
use App\Repository\CourseRepository;
use PHPUnit\Framework\TestCase;

class GeneratedCourseFactoryTest extends TestCase
{
    public function testCreatesTheCompleteCourseGraphWithGeneratedContentAndRelationships(): void
    {
        $subject = $this->subject();
        $repository = $this->courseRepository($subject, []);
        $course = (new GeneratedCourseFactory($repository))->create($this->validData(), $this->parameters($subject));

        self::assertSame('Le prétérit (Simple Past)', $course->getTitle());
        self::assertSame('A course description.', $course->getDescription());
        self::assertSame($subject, $course->getSubject());
        self::assertTrue($subject->getCourses()->contains($course));
        self::assertSame(1, $course->getPosition());
        self::assertCount(3, $course->getLessons());

        foreach ($course->getLessons() as $lessonIndex => $lesson) {
            self::assertSame($course, $lesson->getCourse());
            self::assertSame($lessonIndex + 1, $lesson->getPosition());
            self::assertTrue($course->getLessons()->contains($lesson));
            self::assertCount(3, $lesson->getExercises());

            foreach ($lesson->getExercises() as $exerciseIndex => $exercise) {
                self::assertSame($lesson, $exercise->getLesson());
                self::assertSame($exerciseIndex + 1, $exercise->getPosition());
                self::assertTrue($lesson->getExercises()->contains($exercise));
                self::assertSame(['Correct answer', 'Distractor one', 'Distractor two'], $exercise->getChoices());
                self::assertSame(['Correct answer'], $exercise->getCorrectAnswer());
            }
        }

        self::assertSame('les-verbes-reguliers', $course->getLessons()->get(1)->getSlug());
        self::assertSame('le-preterit-simple-past', $course->getSlug());
        self::assertSame("Examples in one string.\nSecond example.", $course->getLessons()->get(0)->getExamples());
        self::assertSame('Choose the correct answer.', $course->getLessons()->get(0)->getExercises()->first()->getInstruction());
    }

    public function testPositionsANewCourseAfterTheExistingCoursesForItsSubject(): void
    {
        $subject = $this->subject();
        $existingCourses = [
            (new Course())->setPosition(1),
            (new Course())->setPosition(4),
            (new Course())->setPosition(7),
        ];
        $repository = $this->courseRepository($subject, $existingCourses);

        $course = (new GeneratedCourseFactory($repository))->create($this->validData(), $this->parameters($subject));

        self::assertSame(8, $course->getPosition());
    }

    public function testStartsCoursePositionAtOneWhenTheSubjectHasNoCourses(): void
    {
        $subject = $this->subject();
        $repository = $this->courseRepository($subject, []);

        $course = (new GeneratedCourseFactory($repository))->create($this->validData(), $this->parameters($subject));

        self::assertSame(1, $course->getPosition());
    }

    public function testGeneratedSlugsAreServerSideAndStayWithinTheDoctrineLimit(): void
    {
        $subject = $this->subject();
        $data = $this->validData();
        $data['course']['title'] = str_repeat('Œ', 150);
        $data['lessons'][0]['title'] = '!!!';
        $repository = $this->courseRepository($subject, []);

        $course = (new GeneratedCourseFactory($repository))->create($data, $this->parameters($subject));

        self::assertSame(180, strlen((string) $course->getSlug()));
        self::assertSame('lesson-1', $course->getLessons()->first()->getSlug());
        self::assertStringStartsWith('oeoeoe', (string) $course->getSlug());
    }

    /** @param list<Course> $courses */
    private function courseRepository(Subject $subject, array $courses): CourseRepository
    {
        $repository = $this->getMockBuilder(CourseRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['findOrderedForSubject'])
            ->getMock();
        $repository->expects(self::once())
            ->method('findOrderedForSubject')
            ->with($subject)
            ->willReturn($courses);

        return $repository;
    }

    private function subject(): Subject
    {
        return new class extends Subject {
            public function getId(): int
            {
                return 42;
            }
        };
    }

    private function parameters(Subject $subject): GenerationParameters
    {
        return new GenerationParameters($subject, 'Le prétérit', 'beginner', 3, 3);
    }

    /** @return array<string, mixed> */
    private function validData(): array
    {
        $lessons = [];
        for ($lessonPosition = 1; $lessonPosition <= 3; ++$lessonPosition) {
            $exercises = [];
            for ($exercisePosition = 1; $exercisePosition <= 3; ++$exercisePosition) {
                $exercises[] = [
                    'title' => 'Exercise '.$exercisePosition,
                    'type' => 'multiple_choice',
                    'instruction' => 'Choose the correct answer.',
                    'question' => 'Which answer is correct?',
                    'choices' => ['Correct answer', 'Distractor one', 'Distractor two'],
                    'correctAnswer' => ['Correct answer'],
                    'explanation' => 'The first choice is correct.',
                    'position' => $exercisePosition,
                ];
            }

            $lessons[] = [
                'title' => 1 === $lessonPosition ? 'La pratique' : 'Les verbes réguliers',
                'introduction' => 'Introduction '.$lessonPosition,
                'content' => 'Lesson content '.$lessonPosition,
                'examples' => 1 === $lessonPosition ? "Examples in one string.\nSecond example." : null,
                'summary' => 'Summary '.$lessonPosition,
                'position' => $lessonPosition,
                'exercises' => $exercises,
            ];
        }

        return [
            'course' => [
                'title' => 'Le prétérit (Simple Past)',
                'description' => 'A course description.',
            ],
            'lessons' => $lessons,
        ];
    }
}
