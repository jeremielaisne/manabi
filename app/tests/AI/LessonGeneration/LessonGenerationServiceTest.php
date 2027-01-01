<?php

namespace App\Tests\AI\LessonGeneration;

use App\AI\ContentGenerationException;
use App\AI\GeminiContentGenerator;
use App\AI\LessonGeneration\GeneratedLessonJsonValidator;
use App\AI\LessonGeneration\LessonGenerationParameters;
use App\AI\LessonGeneration\LessonGenerationService;
use App\Entity\Subject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

final class LessonGenerationServiceTest extends TestCase
{
    public function testRequestsExactlyOneLessonAndNoExerciseGeneration(): void
    {
        $request = null;
        $generatedJson = json_encode([
            'lesson' => [
                'title' => 'Le prétérit',
                'introduction' => null,
                'content' => 'Contenu.',
                'examples' => null,
                'summary' => 'Résumé.',
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$request, $generatedJson): MockResponse {
            $request = $options['body'];

            return new MockResponse(json_encode([
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [['text' => $generatedJson]]],
                ]],
            ], JSON_THROW_ON_ERROR));
        });
        $service = new LessonGenerationService(
            new GeminiContentGenerator($client, 'test-key', 'test-model'),
            new GeneratedLessonJsonValidator(new IdentityTranslator()),
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()
        );

        $result = $service->generate(new LessonGenerationParameters(self::loadedSubject(), 'Le prétérit', 'beginner'));

        self::assertSame('Le prétérit', $result['lesson']['title']);
        self::assertSame(1, $client->getRequestsCount());
        self::assertIsString($request);
        $payload = json_decode($request, true, 512, JSON_THROW_ON_ERROR);
        $input = $payload['contents'][0]['parts'][0]['text'];
        $instructions = $payload['systemInstruction']['parts'][0]['text'];
        self::assertStringContainsString('"theme":"Le prétérit"', $input);
        self::assertStringContainsString('une seule leçon', $instructions);
        self::assertStringContainsString('N’ajoute aucun exercice, QCM', $instructions);
        self::assertStringNotContainsString('lesson_count', $input);
        self::assertStringNotContainsString('exercises_per_lesson', $input);
        self::assertArrayNotHasKey('exercises', $result['lesson']);
    }

    public function testRejectsInvalidParametersBeforeCallingGemini(): void
    {
        $client = new MockHttpClient(new MockResponse('{}'));
        $service = new LessonGenerationService(
            new GeminiContentGenerator($client, 'test-key', 'test-model'),
            new GeneratedLessonJsonValidator(new IdentityTranslator()),
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()
        );

        try {
            $service->generate(new LessonGenerationParameters(null, 'Theme', 'beginner'));
            self::fail('Invalid parameters should be rejected.');
        } catch (ContentGenerationException $exception) {
            self::assertSame(ContentGenerationException::CATEGORY_PARAMETER_VALIDATION, $exception->category);
        }

        self::assertSame(0, $client->getRequestsCount());
    }

    private static function loadedSubject(): Subject
    {
        return new class extends Subject {
            public function __construct()
            {
                parent::__construct();
                $this->setName('Anglais');
            }

            public function getId(): int
            {
                return 1;
            }
        };
    }
}
