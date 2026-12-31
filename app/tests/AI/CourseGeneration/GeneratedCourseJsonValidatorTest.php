<?php

namespace App\Tests\AI\CourseGeneration;

use App\AI\CourseGeneration\GeneratedCourseJsonException;
use App\AI\CourseGeneration\GeneratedCourseJsonValidator;
use App\AI\CourseGeneration\GenerationParameters;
use App\Entity\Subject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GeneratedCourseJsonValidatorTest extends TestCase
{
    public function testAcceptsAndNormalizesAValidResponse(): void
    {
        $payload = $this->validPayload();
        $payload['lessons'][0]['examples'] = "Example one.\nExample two.";
        $payload['course']['description'] = null;
        $payload['lessons'][0]['introduction'] = null;
        $payload['lessons'][0]['exercises'][0]['instruction'] = null;
        $payload['lessons'][0]['exercises'][0]['explanation'] = null;

        $result = $this->validator()->validate($this->encode($payload), $this->parameters());

        self::assertSame($payload, $result);
    }

    public function testRejectsMalformedJson(): void
    {
        try {
            $this->validator()->validate('{', $this->parameters());
            self::fail('Expected malformed JSON to be rejected.');
        } catch (GeneratedCourseJsonException $exception) {
            self::assertSame(GeneratedCourseJsonException::FAILURE_INVALID, $exception->failure);
            self::assertSame(JSON_ERROR_SYNTAX, $exception->jsonErrorCode);
            self::assertInstanceOf(\JsonException::class, $exception->getPrevious());
            self::assertSame(JSON_ERROR_SYNTAX, $exception->getPrevious()->getCode());
        }
    }

    #[DataProvider('emptyJsonValues')]
    public function testDistinguishesEmptyOrWhitespaceOnlyJson(string $json): void
    {
        try {
            $this->validator()->validate($json, $this->parameters());
            self::fail('Expected empty JSON text to be rejected.');
        } catch (GeneratedCourseJsonException $exception) {
            self::assertSame(GeneratedCourseJsonException::FAILURE_EMPTY, $exception->failure);
            self::assertSame(JSON_ERROR_SYNTAX, $exception->jsonErrorCode);
            self::assertInstanceOf(\JsonException::class, $exception->getPrevious());
        }
    }

    public static function emptyJsonValues(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces and line breaks' => [" \t\r\n "];
    }

    public function testRejectsJsonLargerThanTheByteLimitBeforeDecoding(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('2500000 octets');

        $this->validator()->validate(str_repeat(' ', 2_500_001), $this->parameters());
    }

    public function testRejectsAJsonArrayAtTheRoot(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->validator()->validate('[]', $this->parameters());
    }

    #[DataProvider('invalidPayloads')]
    public function testRejectsInvalidContractPayloads(string $case): void
    {
        $payload = $this->validPayload();
        $payload = $this->mutatePayload($payload, $case);

        $this->expectException(\InvalidArgumentException::class);
        $this->validator()->validate($this->encode($payload), $this->parameters());
    }

    public static function invalidPayloads(): iterable
    {
        yield 'unknown root property' => ['unknown-property'];
        yield 'missing required field' => ['missing-field'];
        yield 'missing nullable field' => ['missing-nullable-field'];
        yield 'required lesson summary is null' => ['null-summary'];
        yield 'wrong JSON type' => ['wrong-type'];
        yield 'lesson count mismatch' => ['lesson-count'];
        yield 'exercise count mismatch' => ['exercise-count'];
        yield 'non sequential lesson position' => ['lesson-position'];
        yield 'non sequential exercise position' => ['exercise-position'];
        yield 'multiple correct answers' => ['multiple-answers'];
        yield 'correct answer absent from choices' => ['answer-not-a-choice'];
        yield 'duplicate choices' => ['duplicate-choices'];
        yield 'title exceeds mapped length' => ['long-title'];
        yield 'lesson content exceeds contract length' => ['long-content'];
        yield 'choice exceeds contract length' => ['long-choice'];
        yield 'unsupported exercise type' => ['unsupported-type'];
        yield 'too few choices' => ['too-few-choices'];
        yield 'choice with surrounding whitespace' => ['choice-whitespace'];
        yield 'exercise title with a line break' => ['title-line-break'];
        yield 'exercise question with a line break' => ['question-line-break'];
        yield 'exercise question with a Unicode line separator' => ['question-unicode-line-break'];
        yield 'exercise instruction with a line break' => ['instruction-line-break'];
        yield 'course title with CRLF' => ['course-title-crlf'];
        yield 'lesson title with a Unicode line separator' => ['lesson-title-unicode-line-break'];
        yield 'choice with CRLF' => ['choice-crlf'];
        yield 'choice with a Unicode line separator' => ['choice-unicode-line-break'];
    }

    private function mutatePayload(array $payload, string $case): array
    {
        switch ($case) {
            case 'unknown-property':
                $payload['unexpected'] = true;
                break;
            case 'missing-field':
                unset($payload['course']['title']);
                break;
            case 'missing-nullable-field':
                unset($payload['lessons'][0]['examples']);
                break;
            case 'null-summary':
                $payload['lessons'][0]['summary'] = null;
                break;
            case 'wrong-type':
                $payload['lessons'][0]['exercises'][0]['choices'] = 'one, two, three';
                break;
            case 'lesson-count':
                array_pop($payload['lessons']);
                break;
            case 'exercise-count':
                array_pop($payload['lessons'][0]['exercises']);
                break;
            case 'lesson-position':
                $payload['lessons'][1]['position'] = 3;
                break;
            case 'exercise-position':
                $payload['lessons'][0]['exercises'][1]['position'] = 3;
                break;
            case 'multiple-answers':
                $payload['lessons'][0]['exercises'][0]['correctAnswer'][] = 'Second answer';
                break;
            case 'answer-not-a-choice':
                $payload['lessons'][0]['exercises'][0]['correctAnswer'] = ['unavailable'];
                break;
            case 'duplicate-choices':
                $payload['lessons'][0]['exercises'][0]['choices'][1] = $payload['lessons'][0]['exercises'][0]['choices'][0];
                break;
            case 'long-title':
                $payload['course']['title'] = str_repeat('t', 151);
                break;
            case 'long-content':
                $payload['lessons'][0]['content'] = str_repeat('c', 12_001);
                break;
            case 'long-choice':
                $payload['lessons'][0]['exercises'][0]['choices'][0] = str_repeat('c', 501);
                break;
            case 'unsupported-type':
                $payload['lessons'][0]['exercises'][0]['type'] = 'free_text';
                break;
            case 'too-few-choices':
                $payload['lessons'][0]['exercises'][0]['choices'] = ['Only choice', 'Another choice'];
                break;
            case 'choice-whitespace':
                $payload['lessons'][0]['exercises'][0]['choices'][0] = ' First choice';
                break;
            case 'title-line-break':
                $payload['lessons'][0]['exercises'][0]['title'] = "Exercise\n title";
                break;
            case 'question-line-break':
                $payload['lessons'][0]['exercises'][0]['question'] = "Question\r\ncontinued";
                break;
            case 'question-unicode-line-break':
                $payload['lessons'][0]['exercises'][0]['question'] = "Question\u{2028}continued";
                break;
            case 'instruction-line-break':
                $payload['lessons'][0]['exercises'][0]['instruction'] = "Choose\nan answer.";
                break;
            case 'course-title-crlf':
                $payload['course']['title'] = "Generated\r\ncourse";
                break;
            case 'lesson-title-unicode-line-break':
                $payload['lessons'][0]['title'] = "Lesson\u{2028}title";
                break;
            case 'choice-crlf':
                $payload['lessons'][0]['exercises'][0]['choices'][0] = "Correct\r\nanswer";
                $payload['lessons'][0]['exercises'][0]['correctAnswer'] = ["Correct\r\nanswer"];
                break;
            case 'choice-unicode-line-break':
                $payload['lessons'][0]['exercises'][0]['choices'][0] = "Correct\u{2028}answer";
                $payload['lessons'][0]['exercises'][0]['correctAnswer'] = ["Correct\u{2028}answer"];
                break;
        }

        return $payload;
    }

    private function validator(): GeneratedCourseJsonValidator
    {
        return new GeneratedCourseJsonValidator();
    }

    private function parameters(): GenerationParameters
    {
        return new GenerationParameters(new Subject(), 'Theme', 'beginner', 3, 3);
    }

    /** @return array<string, mixed> */
    private function validPayload(): array
    {
        $lessons = [];
        for ($lessonPosition = 1; $lessonPosition <= 3; ++$lessonPosition) {
            $exercises = [];
            for ($exercisePosition = 1; $exercisePosition <= 3; ++$exercisePosition) {
                $exercises[] = [
                    'title' => 'Exercise '.$exercisePosition,
                    'type' => 'multiple_choice',
                    'instruction' => 'Choose an answer.',
                    'question' => 'Which answer is correct?',
                    'choices' => ['Correct', 'Incorrect one', 'Incorrect two'],
                    'correctAnswer' => ['Correct'],
                    'explanation' => 'The first option is correct.',
                    'position' => $exercisePosition,
                ];
            }

            $lessons[] = [
                'title' => 'Lesson '.$lessonPosition,
                'introduction' => 'Introduction.',
                'content' => 'Lesson content.',
                'examples' => 'An example.',
                'summary' => 'A summary.',
                'position' => $lessonPosition,
                'exercises' => $exercises,
            ];
        }

        return [
            'course' => [
                'title' => 'Generated course',
                'description' => 'A generated description.',
            ],
            'lessons' => $lessons,
        ];
    }

    private function encode(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
