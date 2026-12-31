<?php

namespace App\AI\CourseGeneration;

use App\Entity\Course;
use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\Subject;
use App\Repository\CourseRepository;
use Symfony\Component\String\Slugger\AsciiSlugger;

/** @phpstan-import-type GeneratedCourseData from GenerationContract */
final class GeneratedCourseFactory
{
    public function __construct(
        private readonly CourseRepository $courseRepository,
    ) {
    }

    /** @param GeneratedCourseData $data */
    public function create(array $data, GenerationParameters $parameters): Course
    {
        $subject = $parameters->subject;
        if (null === $subject || null === $subject->getId()) {
            throw new \InvalidArgumentException('La matière doit être chargée depuis la base de données.');
        }

        $courseData = $data['course'];
        $course = (new Course())
            ->setTitle($courseData['title'])
            ->setSlug($this->slug($courseData['title'], 'course'))
            ->setDescription($courseData['description'])
            ->setPosition($this->nextPosition($subject));
        $course->setSubject($subject);

        foreach ($data['lessons'] as $lessonData) {
            $lesson = (new Lesson())
                ->setTitle($lessonData['title'])
                ->setSlug($this->slug($lessonData['title'], sprintf('lesson-%d', $lessonData['position'])))
                ->setIntroduction($lessonData['introduction'])
                ->setContent($lessonData['content'])
                ->setExamples($lessonData['examples'])
                ->setSummary($lessonData['summary'])
                ->setPosition($lessonData['position']);

            foreach ($lessonData['exercises'] as $exerciseData) {
                $exercise = (new Exercise())
                    ->setTitle($exerciseData['title'])
                    ->setType($exerciseData['type'])
                    ->setInstruction($exerciseData['instruction'])
                    ->setQuestion($exerciseData['question'])
                    ->setChoices($exerciseData['choices'])
                    ->setCorrectAnswer($exerciseData['correctAnswer'])
                    ->setExplanation($exerciseData['explanation'])
                    ->setPosition($exerciseData['position']);

                $lesson->addExercise($exercise);
            }

            $course->addLesson($lesson);
        }

        return $course;
    }

    private function nextPosition(Subject $subject): int
    {
        $nextPosition = 1;

        foreach ($this->courseRepository->findOrderedForSubject($subject) as $existingCourse) {
            $position = $existingCourse->getPosition();
            if (null !== $position) {
                $nextPosition = max($nextPosition, $position + 1);
            }
        }

        return $nextPosition;
    }

    private function slug(string $value, string $fallback): string
    {
        $slug = (new AsciiSlugger())->slug($value)->lower()->toString();
        $slug = rtrim(substr($slug, 0, GenerationContract::MAX_GENERATED_SLUG_LENGTH), '-');

        return '' === $slug ? $fallback : $slug;
    }
}
