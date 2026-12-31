<?php

namespace App\AI\CourseGeneration;

use App\Entity\Subject;
use Symfony\Component\Validator\Constraints as Assert;

final class GenerationParameters
{
    public function __construct(
        #[Assert\NotNull]
        #[Assert\Expression(
            expression: 'this.subject !== null and this.subject.getId() !== null',
            message: 'La matière doit avoir été chargée depuis la base de données.'
        )]
        public ?Subject $subject = null,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: GenerationContract::MAX_THEME_LENGTH)]
        public ?string $theme = null,
        #[Assert\NotBlank]
        #[Assert\Choice(choices: GenerationContract::LEVELS)]
        public ?string $level = null,
        #[Assert\NotNull]
        #[Assert\Range(min: GenerationContract::MIN_LESSONS, max: GenerationContract::MAX_LESSONS)]
        public ?int $lessonCount = null,
        #[Assert\NotNull]
        #[Assert\Range(min: GenerationContract::MIN_EXERCISES_PER_LESSON, max: GenerationContract::MAX_EXERCISES_PER_LESSON)]
        public ?int $exercisesPerLesson = null,
    ) {
    }
}
