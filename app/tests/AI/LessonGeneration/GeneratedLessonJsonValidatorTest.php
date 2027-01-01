<?php

namespace App\Tests\AI\LessonGeneration;

use App\AI\LessonGeneration\GeneratedLessonJsonException;
use App\AI\LessonGeneration\GeneratedLessonJsonValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

final class GeneratedLessonJsonValidatorTest extends TestCase
{
    public function testAcceptsOneLessonWithoutExerciseFields(): void
    {
        $payload = $this->validPayload();

        self::assertSame($payload, $this->validator()->validate(json_encode($payload, JSON_THROW_ON_ERROR)));
    }

    #[DataProvider('invalidPayloads')]
    public function testRejectsAnInvalidLessonContract(array $payload): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->validator()->validate(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public static function invalidPayloads(): iterable
    {
        yield 'unknown root fields including QCM' => [['lesson' => ['title' => 'Lesson', 'introduction' => null, 'content' => 'Content', 'examples' => null, 'summary' => 'Summary', 'exercises' => []]]];
        yield 'missing summary' => [['lesson' => ['title' => 'Lesson', 'introduction' => null, 'content' => 'Content', 'examples' => null]]];
        yield 'multiple lessons root' => [['lesson' => ['title' => 'Lesson'], 'lessons' => []]];
        yield 'non-object root' => [[]];
        yield 'empty title' => [['lesson' => ['title' => ' ', 'introduction' => null, 'content' => 'Content', 'examples' => null, 'summary' => 'Summary']]];
        yield 'multiline title' => [['lesson' => ['title' => "First\nSecond", 'introduction' => null, 'content' => 'Content', 'examples' => null, 'summary' => 'Summary']]];
        yield 'empty content' => [['lesson' => ['title' => 'Lesson', 'introduction' => null, 'content' => '', 'examples' => null, 'summary' => 'Summary']]];
    }

    public function testRejectsMalformedJsonAndReportsItsClassification(): void
    {
        try {
            $this->validator()->validate('{');
            self::fail('Malformed JSON should be rejected.');
        } catch (GeneratedLessonJsonException $exception) {
            self::assertSame(GeneratedLessonJsonException::FAILURE_INVALID, $exception->failure);
            self::assertSame(JSON_ERROR_SYNTAX, $exception->jsonErrorCode);
            self::assertInstanceOf(\JsonException::class, $exception->getPrevious());
        }
    }

    private function validator(): GeneratedLessonJsonValidator
    {
        return new GeneratedLessonJsonValidator(new IdentityTranslator());
    }

    /** @return array{lesson: array{title: string, introduction: ?string, content: string, examples: ?string, summary: string}} */
    private function validPayload(): array
    {
        return [
            'lesson' => [
                'title' => 'Le présent simple',
                'introduction' => null,
                'content' => 'Un contenu de cours.',
                'examples' => 'Un exemple.',
                'summary' => 'À retenir.',
            ],
        ];
    }
}
