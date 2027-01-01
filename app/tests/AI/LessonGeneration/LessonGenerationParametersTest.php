<?php

namespace App\Tests\AI\LessonGeneration;

use App\AI\LessonGeneration\GenerationLevel;
use App\AI\LessonGeneration\LessonGenerationContract;
use App\AI\LessonGeneration\LessonGenerationParameters;
use App\Entity\Subject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class LessonGenerationParametersTest extends TestCase
{
    public function testAcceptsEverySupportedLevel(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        foreach (GenerationLevel::cases() as $level) {
            self::assertCount(0, $validator->validate(new LessonGenerationParameters(self::loadedSubject(), 'Le prétérit', $level)));
        }
    }

    #[DataProvider('invalidParameters')]
    public function testRejectsInvalidParameters(LessonGenerationParameters $parameters, string $expectedProperty): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();
        $paths = array_map(
            static fn ($violation): string => $violation->getPropertyPath(),
            iterator_to_array($validator->validate($parameters))
        );

        self::assertContains($expectedProperty, $paths);
    }

    public static function invalidParameters(): iterable
    {
        yield 'subject required' => [new LessonGenerationParameters(null, 'Theme', GenerationLevel::Beginner), 'subject'];
        yield 'subject must be persisted' => [new LessonGenerationParameters(new Subject(), 'Theme', GenerationLevel::Beginner), 'subject'];
        yield 'theme required' => [new LessonGenerationParameters(self::loadedSubject(), ' ', GenerationLevel::Beginner), 'theme'];
        yield 'theme length bounded' => [new LessonGenerationParameters(self::loadedSubject(), str_repeat('x', LessonGenerationContract::MAX_THEME_LENGTH + 1), GenerationLevel::Beginner), 'theme'];
        yield 'level required' => [new LessonGenerationParameters(self::loadedSubject(), 'Theme', null), 'level'];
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
