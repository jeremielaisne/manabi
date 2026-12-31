<?php

namespace App\Tests\AI\CourseGeneration;

use App\AI\CourseGeneration\CourseGenerationException;
use App\AI\CourseGeneration\CourseGenerationService;
use App\AI\CourseGeneration\GeminiContentGenerator;
use App\AI\CourseGeneration\GeneratedCourseJsonException;
use App\AI\CourseGeneration\GeneratedCourseJsonValidator;
use App\AI\CourseGeneration\GenerationParameters;
use App\Entity\Subject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Validator\Validation;

final class CourseGenerationServiceTest extends TestCase
{
    public function testPassesRequestedSubjectThemeLevelAndCountsToProviderAndReturnsValidatedData(): void
    {
        $requestPayload = null;
        $generatedJson = $this->generatedJson(3, 4);
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requestPayload, $generatedJson): MockResponse {
            $requestPayload = json_decode($options['body'], true, 512, JSON_THROW_ON_ERROR);

            return new MockResponse(self::responseBody($generatedJson));
        });
        $service = $this->service($httpClient);
        $parameters = new GenerationParameters($this->subject('Anglais'), 'Le prétérit', 'intermediate', 3, 4);

        $result = $service->generate($parameters);

        self::assertIsArray($requestPayload);
        $input = $requestPayload['contents'][0]['parts'][0]['text'];
        $instructions = $requestPayload['systemInstruction']['parts'][0]['text'];
        self::assertStringContainsString('"subject":"Anglais"', $input);
        self::assertStringContainsString('"theme":"Le prétérit"', $input);
        self::assertStringContainsString('"level":"intermediate"', $input);
        self::assertStringContainsString('"lesson_count":3', $input);
        self::assertStringContainsString('"exercises_per_lesson":4', $input);
        self::assertStringContainsString('en anglais', $instructions);
        self::assertStringContainsString('Produis uniquement un objet JSON valide', $instructions);
        self::assertStringContainsString('sans balise Markdown, préambule ni texte après le JSON', $instructions);
        self::assertStringContainsString('Les seules clés racine sont course et lessons', $instructions);
        self::assertStringContainsString('exactement le nombre demandé de leçons', $instructions);
        self::assertStringContainsString('exactement le nombre demandé d’exercices', $instructions);
        self::assertSame('application/json', $requestPayload['generationConfig']['responseMimeType']);
        self::assertArrayNotHasKey('responseJsonSchema', $requestPayload['generationConfig']);
        self::assertSame('Course generated for testing', $result['course']['title']);
        self::assertCount(3, $result['lessons']);
        self::assertCount(4, $result['lessons'][0]['exercises']);
    }

    public function testNonEnglishSubjectRequestsFrenchContentAndExplanations(): void
    {
        $requestBody = null;
        $generatedJson = $this->generatedJson(3, 3);
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requestBody, $generatedJson): MockResponse {
            $requestBody = $options['body'];

            return new MockResponse(self::responseBody($generatedJson));
        });
        $service = $this->service($httpClient);

        $service->generate(new GenerationParameters($this->subject('Musique'), 'Les intervalles', 'beginner', 3, 3));

        self::assertIsString($requestBody);
        $payload = json_decode($requestBody, true, 512, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('en français', $payload['systemInstruction']['parts'][0]['text']);
        self::assertStringContainsString('« Musique »', $payload['systemInstruction']['parts'][0]['text']);
    }

    public function testRejectsNonconformingGeneratedJson(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody('{"course":{},"lessons":[]}')));

        try {
            $this->service($httpClient)->generate(new GenerationParameters($this->subject('Anglais'), 'Theme', 'beginner', 3, 3));
            self::fail('Expected nonconforming generated JSON to be rejected.');
        } catch (CourseGenerationException $exception) {
            self::assertStringContainsString('ne respecte pas le contrat', $exception->getMessage());
            self::assertSame(CourseGenerationException::CATEGORY_GEMINI_RESPONSE, $exception->category);
            self::assertInstanceOf(\InvalidArgumentException::class, $exception->getPrevious());
            self::assertNull($exception->getPrevious()->getPrevious());
        }
    }

    public function testMalformedGeneratedJsonIsClassifiedAndPreservesJsonException(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody('{invalid')));

        try {
            $this->service($httpClient)->generate(new GenerationParameters($this->subject('Anglais'), 'Theme', 'beginner', 3, 3));
            self::fail('Expected malformed generated JSON to be rejected.');
        } catch (CourseGenerationException $exception) {
            self::assertSame(CourseGenerationException::CATEGORY_JSON_DECODING, $exception->category);
            self::assertSame(GeneratedCourseJsonException::FAILURE_INVALID, $exception->jsonDecodeFailure);
            self::assertSame(JSON_ERROR_SYNTAX, $exception->jsonErrorCode);
            self::assertInstanceOf(\InvalidArgumentException::class, $exception->getPrevious());
            self::assertInstanceOf(\JsonException::class, $exception->getPrevious()->getPrevious());
            self::assertSame(JSON_ERROR_SYNTAX, $exception->getPrevious()->getPrevious()->getCode());
        }
    }

    public function testEmptyGeneratedJsonIsClassifiedWithoutIncludingItsContent(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody(" \t\r\n ")));

        try {
            $this->service($httpClient)->generate(new GenerationParameters($this->subject('Anglais'), 'Theme', 'beginner', 3, 3));
            self::fail('Expected empty generated JSON to be rejected.');
        } catch (CourseGenerationException $exception) {
            self::assertSame(CourseGenerationException::CATEGORY_JSON_DECODING, $exception->category);
            self::assertSame(GeneratedCourseJsonException::FAILURE_EMPTY, $exception->jsonDecodeFailure);
            self::assertSame(JSON_ERROR_SYNTAX, $exception->jsonErrorCode);
            self::assertStringNotContainsString("\t", $exception->getMessage());
        }
    }

    public function testInvalidParametersAreRejectedBeforeCallingProvider(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(self::responseBody('{}')));

        try {
            $this->service($httpClient)->generate(new GenerationParameters(null, 'Theme', 'beginner', 3, 3));
            self::fail('Expected invalid parameters to be rejected.');
        } catch (CourseGenerationException $exception) {
            self::assertStringContainsString('paramètres', $exception->getMessage());
            self::assertSame(CourseGenerationException::CATEGORY_PARAMETER_VALIDATION, $exception->category);
        }

        self::assertSame(0, $httpClient->getRequestsCount());
    }

    private function service(MockHttpClient $httpClient): CourseGenerationService
    {
        return new CourseGenerationService(
            new GeminiContentGenerator($httpClient, 'test-api-key', 'test-model'),
            new GeneratedCourseJsonValidator(),
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()
        );
    }

    private function subject(string $name): Subject
    {
        return new class($name) extends Subject {
            public function __construct(string $name)
            {
                parent::__construct();
                $this->setName($name);
            }

            public function getId(): int
            {
                return 1;
            }
        };
    }

    private function generatedJson(int $lessonCount, int $exerciseCount): string
    {
        $lessons = [];
        for ($lessonPosition = 1; $lessonPosition <= $lessonCount; ++$lessonPosition) {
            $exercises = [];
            for ($exercisePosition = 1; $exercisePosition <= $exerciseCount; ++$exercisePosition) {
                $answer = sprintf('answer-%d', $exercisePosition);
                $exercises[] = [
                    'title' => sprintf('Question %d', $exercisePosition),
                    'type' => 'multiple_choice',
                    'instruction' => null,
                    'question' => sprintf('Question for lesson %d?', $lessonPosition),
                    'choices' => [$answer, 'option-b', 'option-c'],
                    'correctAnswer' => [$answer],
                    'explanation' => 'Explanation in French.',
                    'position' => $exercisePosition,
                ];
            }

            $lessons[] = [
                'title' => sprintf('Lesson %d', $lessonPosition),
                'introduction' => null,
                'content' => 'Content for this lesson.',
                'examples' => null,
                'summary' => 'Lesson summary.',
                'position' => $lessonPosition,
                'exercises' => $exercises,
            ];
        }

        return json_encode([
            'course' => [
                'title' => 'Course generated for testing',
                'description' => 'A course description.',
            ],
            'lessons' => $lessons,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private static function responseBody(string $generatedJson): string
    {
        return json_encode([
            'candidates' => [[
                'finishReason' => 'STOP',
                'content' => [
                    'role' => 'model',
                    'parts' => [['text' => $generatedJson]],
                ],
            ]],
        ], JSON_THROW_ON_ERROR);
    }
}
