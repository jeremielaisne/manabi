<?php

namespace App\AI\LessonGeneration;

use App\Entity\Course;
use App\Entity\Subject;
use App\Enum\GenerationLevel;
use Symfony\Component\Validator\Constraints as Assert;

final class LessonGenerationParameters
{
    public function __construct(
        #[Assert\NotNull(message: 'lesson_generation.validation.subject_required')]
        #[Assert\Expression(
            expression: 'this.subject !== null and this.subject.getId() !== null',
            message: 'lesson_generation.validation.subject_not_persisted'
        )]
        public ?Subject $subject = null,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: LessonGenerationContract::MAX_THEME_LENGTH)]
        public ?string $theme = null,
        #[Assert\NotNull]
        public ?GenerationLevel $level = null,
        public ?Course $course = null,
        public bool $createNewCourse = false,
        #[Assert\Length(max: 150)]
        public ?string $newCourseTitle = null,
    ) {
    }
}
