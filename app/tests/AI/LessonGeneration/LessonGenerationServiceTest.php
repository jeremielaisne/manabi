<?php

namespace App\Tests\AI\LessonGeneration;

use App\AI\ContentGenerationException;
use App\AI\GeminiContentGenerator;
use App\AI\GeminiUsageTracker;
use App\AI\LessonGeneration\GeneratedLessonJsonValidator;
use App\AI\LessonGeneration\LessonGenerationParameters;
use App\AI\LessonGeneration\LessonGenerationService;
use App\Entity\Subject;
use App\Enum\ContentGenerationErrorCategory;
use App\Enum\GenerationLevel;
use App\Repository\GeminiDailyUsageRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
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
            $this->generator($client, self::translator()),
            new GeneratedLessonJsonValidator(self::translator()),
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(),
            self::translator()
        );

        $result = $service->generate(new LessonGenerationParameters(self::loadedSubject(), 'Le prétérit', GenerationLevel::Beginner));

        self::assertSame('Le prétérit', $result['lesson']['title']);
        self::assertSame(1, $client->getRequestsCount());
        self::assertIsString($request);
        $payload = json_decode($request, true, 512, JSON_THROW_ON_ERROR);
        $input = $payload['contents'][0]['parts'][0]['text'];
        $instructions = $payload['systemInstruction']['parts'][0]['text'];
        self::assertStringContainsString('"theme":"Le prétérit"', $input);
        self::assertStringContainsString('"subject":"Anglais"', $input);
        self::assertStringContainsString('une seule leçon', $instructions);
        self::assertStringContainsString('N’ajoute aucun exercice, QCM', $instructions);
        self::assertStringContainsString('maximum 150 caractères', $instructions);
        self::assertStringContainsString('Le niveau demandé est « Débutant »', $instructions);
        self::assertStringContainsString('Tous les textes pédagogiques doivent toujours être rédigés en français', $instructions);
        self::assertStringContainsString('accompagne systématiquement chaque exemple de sa traduction française', $instructions);
        self::assertStringContainsString('Le champ « examples » doit rester une seule chaîne, jamais un tableau', $instructions);
        self::assertStringNotContainsString('lesson_count', $input);
        self::assertStringNotContainsString('exercises_per_lesson', $input);
        self::assertArrayNotHasKey('exercises', $result['lesson']);
    }

    public function testRejectsInvalidParametersBeforeCallingGemini(): void
    {
        $client = new MockHttpClient(new MockResponse('{}'));
        $service = new LessonGenerationService(
            $this->generator($client, self::translator()),
            new GeneratedLessonJsonValidator(self::translator()),
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(),
            self::translator()
        );

        try {
            $service->generate(new LessonGenerationParameters(null, 'Theme', GenerationLevel::Beginner));
            self::fail('Invalid parameters should be rejected.');
        } catch (ContentGenerationException $exception) {
            self::assertSame(ContentGenerationErrorCategory::ParameterValidation, $exception->category);
            self::assertSame(
                self::translator()->trans('lesson_generation.validation.invalid_parameters', domain: 'messages'),
                $exception->getMessage()
            );
        }

        self::assertSame(0, $client->getRequestsCount());
    }

    public function testProviderContractExceptionHasTranslatedMessageWithoutResponseContent(): void
    {
        $translator = self::translator('en');
        $responseText = '{"unexpected":"generated content marker"}';
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode([
            'candidates' => [[
                'finishReason' => 'STOP',
                'content' => ['parts' => [['text' => $responseText]]],
            ]],
        ], JSON_THROW_ON_ERROR)));
        $service = new LessonGenerationService(
            $this->generator($client, $translator),
            new GeneratedLessonJsonValidator($translator),
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(),
            $translator
        );

        try {
            $service->generate(new LessonGenerationParameters(self::loadedSubject(), 'Theme', GenerationLevel::Beginner));
            self::fail('Invalid provider content should be rejected.');
        } catch (ContentGenerationException $exception) {
            self::assertSame(ContentGenerationErrorCategory::GeminiResponse, $exception->category);
            self::assertSame(
                $translator->trans('lesson_generation.validation.provider_contract', domain: 'messages'),
                $exception->getMessage()
            );
            self::assertStringNotContainsString('unexpected', $exception->getMessage());
            self::assertStringNotContainsString('generated content marker', $exception->getMessage());
        }
    }

    public function testPromptUsesEnglishTranslationWithDynamicValues(): void
    {
        $translator = self::translator('en');
        $instructions = null;
        $generatedJson = json_encode([
            'lesson' => [
                'title' => 'Japanese basics',
                'introduction' => null,
                'content' => 'Lesson content.',
                'examples' => null,
                'summary' => 'Summary.',
            ],
        ], JSON_THROW_ON_ERROR);
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$instructions, $generatedJson): MockResponse {
            $payload = json_decode($options['body'], true, 512, JSON_THROW_ON_ERROR);
            $instructions = $payload['systemInstruction']['parts'][0]['text'];

            return new MockResponse(json_encode([
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [['text' => $generatedJson]]],
                ]],
            ], JSON_THROW_ON_ERROR));
        });
        $service = new LessonGenerationService(
            $this->generator($client, $translator),
            new GeneratedLessonJsonValidator($translator),
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(),
            $translator
        );

        $service->generate(new LessonGenerationParameters(
            self::loadedSubject('Japonais', 'japonais'),
            'Les hiragana',
            GenerationLevel::Intermediate
        ));

        self::assertIsString($instructions);
        self::assertStringContainsString('Create exactly one complete educational lesson', $instructions);
        self::assertStringContainsString('at most 150 characters', $instructions);
        self::assertStringContainsString('The requested level is "Intermediate"', $instructions);
        self::assertStringContainsString('The subject is "Japonais"', $instructions);
        self::assertStringContainsString('All pedagogical prose must always be written in French, regardless of the subject or interface language', $instructions);
        self::assertStringContainsString('always accompany every example with its French translation', $instructions);
        self::assertStringContainsString('For Japanese, use the appropriate Japanese writing systems (hiragana, katakana, kanji)', $instructions);
        self::assertStringContainsString('include romaji when relevant', $instructions);
        self::assertStringContainsString('Optional fields must always be present', $instructions);
        self::assertStringContainsString('Do not add any exercise, multiple-choice question', $instructions);
        self::assertStringContainsString('"examples" (a non-empty string or null', $instructions);
        self::assertStringNotContainsString('%title_limit%', $instructions);
    }

    public function testPromptKeepsNonLanguageSubjectsInFrench(): void
    {
        $translator = self::translator('en');
        $instructions = null;
        $generatedJson = json_encode([
            'lesson' => [
                'title' => 'Chess basics',
                'introduction' => null,
                'content' => 'Lesson content.',
                'examples' => null,
                'summary' => 'Summary.',
            ],
        ], JSON_THROW_ON_ERROR);
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$instructions, $generatedJson): MockResponse {
            $payload = json_decode($options['body'], true, 512, JSON_THROW_ON_ERROR);
            $instructions = $payload['systemInstruction']['parts'][0]['text'];

            return new MockResponse(json_encode([
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [['text' => $generatedJson]]],
                ]],
            ], JSON_THROW_ON_ERROR));
        });
        $service = new LessonGenerationService(
            $this->generator($client, $translator),
            new GeneratedLessonJsonValidator($translator),
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(),
            $translator
        );

        $service->generate(new LessonGenerationParameters(
            self::loadedSubject('Échecs', 'echecs'),
            'Les déplacements des pièces',
            GenerationLevel::Beginner
        ));

        self::assertIsString($instructions);
        self::assertStringContainsString('The subject is "Échecs"', $instructions);
        self::assertStringContainsString('For a subject that is not a foreign language, also write examples and explanations in French', $instructions);
    }

    private static function loadedSubject(string $name = 'Anglais', ?string $slug = null): Subject
    {
        return new class($name, $slug) extends Subject {
            public function __construct(string $name, ?string $slug)
            {
                parent::__construct();
                $this->setName($name);
                if (null !== $slug) {
                    $this->setSlug($slug);
                }
            }

            public function getId(): int
            {
                return 1;
            }
        };
    }

    private static function translator(string $locale = 'fr'): Translator
    {
        $translator = new Translator($locale);
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', dirname(__DIR__, 3).'/translations/messages.fr.yaml', 'fr', 'messages');
        $translator->addResource('yaml', dirname(__DIR__, 3).'/translations/messages.en.yaml', 'en', 'messages');

        return $translator;
    }

    private function generator(MockHttpClient $client, Translator $translator): GeminiContentGenerator
    {
        $usageRepository = $this->createStub(GeminiDailyUsageRepository::class);
        $usageRepository->method('incrementIfBelowLimit')->willReturn(true);
        $usageTracker = new GeminiUsageTracker($usageRepository, new MockClock('2027-01-01'), $translator, 20);

        return new GeminiContentGenerator(
            $client,
            'test-key',
            'test-model',
            $translator,
            'https://generativelanguage.googleapis.com/v1beta/models/',
            180,
            240,
            2_565_536,
            65_536,
            8_000,
            $usageTracker
        );
    }
}
