<?php

namespace App\Tests\AI\CourseGeneration;

use App\AI\CourseGeneration\GenerationContract;
use App\AI\CourseGeneration\GenerationParameters;
use App\Entity\Subject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class GenerationParametersTest extends TestCase
{
    public function testAcceptsValidGenerationParameters(): void
    {
        self::assertCount(0, $this->validator()->validate($this->validParameters()));
    }

    public function testAcceptsEverySupportedLevel(): void
    {
        foreach (GenerationContract::LEVELS as $level) {
            self::assertCount(
                0,
                $this->validator()->validate(new GenerationParameters(self::loadedSubject(), 'Theme', $level, 3, 3)),
                sprintf('Expected level "%s" to be accepted.', $level)
            );
        }
    }

    #[DataProvider('invalidParameters')]
    public function testRejectsInvalidGenerationParameters(GenerationParameters $parameters, string $expectedProperty): void
    {
        $paths = array_map(
            static fn ($violation): string => $violation->getPropertyPath(),
            iterator_to_array($this->validator()->validate($parameters))
        );

        self::assertContains($expectedProperty, $paths);
    }

    public static function invalidParameters(): iterable
    {
        yield 'subject is required' => [new GenerationParameters(null, 'Theme', 'beginner', 3, 3), 'subject'];
        yield 'subject has not been loaded' => [new GenerationParameters(new Subject(), 'Theme', 'beginner', 3, 3), 'subject'];
        yield 'theme is required' => [new GenerationParameters(self::loadedSubject(), '   ', 'beginner', 3, 3), 'theme'];
        yield 'theme has a maximum length' => [new GenerationParameters(self::loadedSubject(), str_repeat('x', GenerationContract::MAX_THEME_LENGTH + 1), 'beginner', 3, 3), 'theme'];
        yield 'level must be supported' => [new GenerationParameters(self::loadedSubject(), 'Theme', 'expert', 3, 3), 'level'];
        yield 'lesson count is too small' => [new GenerationParameters(self::loadedSubject(), 'Theme', 'beginner', 2, 3), 'lessonCount'];
        yield 'lesson count is too large' => [new GenerationParameters(self::loadedSubject(), 'Theme', 'beginner', 9, 3), 'lessonCount'];
        yield 'exercise count is too small' => [new GenerationParameters(self::loadedSubject(), 'Theme', 'beginner', 3, 2), 'exercisesPerLesson'];
        yield 'exercise count is too large' => [new GenerationParameters(self::loadedSubject(), 'Theme', 'beginner', 3, 6), 'exercisesPerLesson'];
    }

    private function validator(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();
    }

    private function validParameters(): GenerationParameters
    {
        return new GenerationParameters(self::loadedSubject(), 'Le prétérit', 'beginner', 5, 3);
    }

    private static function loadedSubject(): Subject
    {
        return new class extends Subject {
            public function getId(): int
            {
                return 1;
            }
        };
    }
}
