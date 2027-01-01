<?php

namespace App\AI\LessonGeneration;

use App\Entity\Subject;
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
        #[Assert\NotBlank]
        #[Assert\Choice(choices: LessonGenerationContract::LEVELS)]
        public ?string $level = null,
    ) {
    }
}
