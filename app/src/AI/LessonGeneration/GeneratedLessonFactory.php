<?php

namespace App\AI\LessonGeneration;

use App\Entity\Course;
use App\Entity\Lesson;
use Symfony\Component\String\Slugger\AsciiSlugger;

/** @phpstan-import-type GeneratedLessonData from LessonGenerationContract */
final class GeneratedLessonFactory
{
    /** @param GeneratedLessonData $data */
    public function create(array $data, Course $course): Lesson
    {
        $position = 1;
        foreach ($course->getLessons() as $existingLesson) {
            $existingPosition = $existingLesson->getPosition();
            if (null !== $existingPosition) {
                $position = max($position, $existingPosition + 1);
            }
        }

        $lesson = (new Lesson())
            ->setTitle($data['title'])
            ->setSlug($this->slug($data['title']))
            ->setIntroduction($data['introduction'])
            ->setContent($data['content'])
            ->setExamples($data['examples'])
            ->setSummary($data['summary'])
            ->setPosition($position);

        $course->addLesson($lesson);

        return $lesson;
    }

    private function slug(string $value): string
    {
        $slug = (new AsciiSlugger())->slug($value)->lower()->toString();
        $slug = rtrim(substr($slug, 0, LessonGenerationContract::MAX_GENERATED_SLUG_LENGTH), '-');

        return '' === $slug ? 'lesson' : $slug;
    }
}
