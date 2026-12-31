<?php

namespace App\Tests\Controller;

use App\AI\CourseGeneration\CourseGenerationException;
use App\AI\CourseGeneration\GeminiContentGenerator;
use App\AI\CourseGeneration\GeneratedCourseJsonException;
use App\Entity\Course;
use App\Entity\LearningDomain;
use App\Entity\Subject;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Monolog\Handler\TestHandler;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CourseGenerationControllerTest extends WebTestCase
{
    private const TEST_USERNAME = 'course-generation-test-admin';
    private const TEST_PASSWORD = 'test-password-only-for-course-generation';

    private KernelBrowser $client;

    /**
     * @var array<string, array{server_exists: bool, server: mixed, env_exists: bool, env: mixed, process: string|false}>
     */
    private array $originalEnvironment = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setEnvironmentVariable('APP_ENV', 'test');
        $this->setEnvironmentVariable('MANABI_ADMIN_USERNAME', self::TEST_USERNAME);
        $this->setEnvironmentVariable(
            'MANABI_ADMIN_PASSWORD_HASH',
            password_hash(self::TEST_PASSWORD, PASSWORD_BCRYPT, ['cost' => 4])
        );
        $this->setEnvironmentVariable('DATABASE_URL', 'sqlite:///:memory:');

        $this->client = static::createClient();
        $this->client->disableReboot();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConfiguration()->setUseSchemaEditorApi(true);
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $this->createSubject($entityManager, 'Anglais', 'english');
    }

    protected function tearDown(): void
    {
        foreach ($this->originalEnvironment as $name => $values) {
            if ($values['server_exists']) {
                $_SERVER[$name] = $values['server'];
            } else {
                unset($_SERVER[$name]);
            }

            if ($values['env_exists']) {
                $_ENV[$name] = $values['env'];
            } else {
                unset($_ENV[$name]);
            }

            if (false === $values['process']) {
                putenv($name);
            } else {
                putenv($name.'='.$values['process']);
            }
        }

        parent::tearDown();
    }

    public function testAnonymousVisitorIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/admin/course-generation');

        self::assertResponseRedirects('/login');
    }

    public function testAdministratorCanViewTheFormAndExistingSubjects(): void
    {
        $this->loginAsAdministrator();
        $crawler = $this->client->request('GET', '/admin/course-generation');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Configurer une génération');
        self::assertSelectorExists('form[name="course_generation_parameters"]');
        self::assertSelectorExists('select[name="course_generation_parameters[subject]"]');
        self::assertSelectorExists('input[name="course_generation_parameters[theme]"]');
        self::assertSelectorExists('select[name="course_generation_parameters[level]"]');
        self::assertSelectorExists('input[name="course_generation_parameters[lessonCount]"]');
        self::assertSelectorExists('input[name="course_generation_parameters[exercisesPerLesson]"]');
        self::assertSelectorExists('a[href="/"]');
        self::assertSelectorExists(sprintf('select[name="course_generation_parameters[subject]"] option[value="%d"]', $this->subjectId()));
        self::assertSelectorTextContains(
            sprintf('select[name="course_generation_parameters[subject]"] option[value="%d"]', $this->subjectId()),
            'Anglais'
        );
        self::assertSelectorExists('a[href="/admin/course-generation"]');
        self::assertGreaterThanOrEqual(2, $crawler->filter('select[name="course_generation_parameters[subject]"] option')->count());
    }

    public function testInvalidThemeAndOutOfRangeCountsAreRejected(): void
    {
        $subject = $this->subjectId();
        $this->loginAsAdministrator();
        $crawler = $this->client->request('GET', '/admin/course-generation');
        $form = $crawler->selectButton('Générer le cours')->form([
            'course_generation_parameters[subject]' => (string) $subject,
            'course_generation_parameters[theme]' => '   ',
            'course_generation_parameters[level]' => 'beginner',
            'course_generation_parameters[lessonCount]' => '2',
            'course_generation_parameters[exercisesPerLesson]' => '6',
        ]);

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.generation-form ul li');
        self::assertSelectorNotExists('[role="status"]');
    }

    public function testValidParametersRenderCoursePreviewWithoutSavingACourse(): void
    {
        $subject = $this->subjectId();
        $this->installGeneratedResponse();
        $this->loginAsAdministrator();
        $crawler = $this->client->request('GET', '/admin/course-generation');
        $form = $crawler->selectButton('Générer le cours')->form([
            'course_generation_parameters[subject]' => (string) $subject,
            'course_generation_parameters[theme]' => 'Le prétérit',
            'course_generation_parameters[level]' => 'beginner',
            'course_generation_parameters[lessonCount]' => '5',
            'course_generation_parameters[exercisesPerLesson]' => '3',
        ]);

        $crawler = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Prévisualisation du cours');
        self::assertSelectorTextContains('.course-preview-title', 'Cours généré');
        self::assertSelectorTextContains('.course-preview-description', 'Description du cours.');
        self::assertSelectorTextContains('[role="status"]', 'Le cours et son contenu ne sont pas enregistrés');
        self::assertCount(5, $crawler->filter('.course-preview-lesson'));
        self::assertCount(15, $crawler->filter('.course-preview-exercise'));
        self::assertSelectorTextContains('.course-preview-introduction', 'Aucune introduction.');
        self::assertSelectorTextContains('.course-preview-content', 'Contenu de la leçon.');
        self::assertSelectorTextContains('.course-preview-examples', 'Aucun exemple.');
        self::assertSelectorTextContains('.course-preview-summary', 'Résumé de la leçon.');
        self::assertSelectorTextContains('.course-preview-exercise-question', 'Question for lesson 1?');
        self::assertSelectorTextContains('.course-preview-choices', 'answer-1');
        self::assertSelectorTextContains('.course-preview-correct-answer', 'Bonne réponse');
        self::assertSelectorTextContains('.course-preview-exercise-explanation', 'Explication pédagogique.');
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));

        $this->client->click($crawler->selectLink('Retour au formulaire de génération')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[name="course_generation_parameters"]');
        self::assertSelectorNotExists('.course-preview');
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));
    }

    public function testGenerationFailureIsLoggedWithSafeContextAndGenericUserMessage(): void
    {
        $this->installProviderError(400, json_encode([
            'error' => [
                'code' => 400,
                'status' => 'INVALID_ARGUMENT',
                'message' => 'PRIVATE_PROVIDER_RESPONSE_MARKER',
            ],
        ], JSON_THROW_ON_ERROR));
        $this->loginAsAdministrator();
        $logger = static::getContainer()->get('monolog.logger');
        $handler = new TestHandler();
        $logger->pushHandler($handler);

        $crawler = $this->client->request('GET', '/admin/course-generation');
        $form = $crawler->selectButton('Générer le cours')->form([
            'course_generation_parameters[subject]' => (string) $this->subjectId(),
            'course_generation_parameters[theme]' => 'PRIVATE_THEME_MARKER',
            'course_generation_parameters[level]' => 'beginner',
            'course_generation_parameters[lessonCount]' => '3',
            'course_generation_parameters[exercisesPerLesson]' => '3',
        ]);

        $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'La génération a échoué. Vérifiez la configuration du fournisseur ou réessayez plus tard.');
        self::assertCount(1, $handler->getRecords());
        $record = $handler->getRecords()[0];
        self::assertSame('ERROR', $record['level_name']);
        self::assertSame(CourseGenerationException::CATEGORY_GEMINI_HTTP, $record['context']['category']);
        self::assertSame(400, $record['context']['http_status']);
        self::assertSame('INVALID_ARGUMENT', $record['context']['provider_error_status']);
        self::assertSame(400, $record['context']['provider_error_code']);
        self::assertSame(CourseGenerationException::class, $record['context']['exception_class']);

        $loggedRecord = json_encode($record, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('PRIVATE_PROVIDER_RESPONSE_MARKER', $loggedRecord);
        self::assertStringNotContainsString('PRIVATE_THEME_MARKER', $loggedRecord);
        self::assertStringNotContainsString('diagnostic-test-api-key', $loggedRecord);
        $logger->popHandler();
    }

    public function testUnexpectedGenerationFailureLogsItsClassWithoutTechnicalMessage(): void
    {
        $this->installUnexpectedFailure();
        $this->loginAsAdministrator();
        $logger = static::getContainer()->get('monolog.logger');
        $handler = new TestHandler();
        $logger->pushHandler($handler);

        $crawler = $this->client->request('GET', '/admin/course-generation');
        $form = $crawler->selectButton('Générer le cours')->form([
            'course_generation_parameters[subject]' => (string) $this->subjectId(),
            'course_generation_parameters[theme]' => 'Theme de test',
            'course_generation_parameters[level]' => 'beginner',
            'course_generation_parameters[lessonCount]' => '3',
            'course_generation_parameters[exercisesPerLesson]' => '3',
        ]);

        $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'La génération a échoué. Vérifiez la configuration du fournisseur ou réessayez plus tard.');
        self::assertCount(1, $handler->getRecords());
        $record = $handler->getRecords()[0];
        self::assertSame('ERROR', $record['level_name']);
        self::assertSame(CourseGenerationException::CATEGORY_UNEXPECTED, $record['context']['category']);
        self::assertSame(\LogicException::class, $record['context']['exception_class']);
        self::assertArrayNotHasKey('technical_message', $record['context']);
        self::assertStringNotContainsString('PRIVATE_UNEXPECTED_EXCEPTION_MARKER', json_encode($record, JSON_THROW_ON_ERROR));
        $logger->popHandler();
    }

    public function testMalformedGeneratedJsonLogsOnlySafeDecodeMetadata(): void
    {
        $this->installGeneratedText('{PRIVATE_GENERATED_CONTENT_MARKER');
        $this->loginAsAdministrator();
        $logger = static::getContainer()->get('monolog.logger');
        $handler = new TestHandler();
        $logger->pushHandler($handler);

        $crawler = $this->client->request('GET', '/admin/course-generation');
        $form = $crawler->selectButton('Générer le cours')->form([
            'course_generation_parameters[subject]' => (string) $this->subjectId(),
            'course_generation_parameters[theme]' => 'Theme de test',
            'course_generation_parameters[level]' => 'beginner',
            'course_generation_parameters[lessonCount]' => '3',
            'course_generation_parameters[exercisesPerLesson]' => '3',
        ]);

        $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $handler->getRecords());
        $record = $handler->getRecords()[0];
        self::assertSame(CourseGenerationException::CATEGORY_JSON_DECODING, $record['context']['category']);
        self::assertSame(GeneratedCourseJsonException::FAILURE_INVALID, $record['context']['json_decode_failure']);
        self::assertSame(JSON_ERROR_SYNTAX, $record['context']['json_error_code']);
        self::assertStringNotContainsString('PRIVATE_GENERATED_CONTENT_MARKER', json_encode($record, JSON_THROW_ON_ERROR));
        $logger->popHandler();
    }

    private function installGeneratedResponse(): void
    {
        $lessons = [];
        for ($lessonPosition = 1; $lessonPosition <= 5; ++$lessonPosition) {
            $exercises = [];
            for ($exercisePosition = 1; $exercisePosition <= 3; ++$exercisePosition) {
                $answer = sprintf('answer-%d', $exercisePosition);
                $exercises[] = [
                    'title' => sprintf('Question %d', $exercisePosition),
                    'type' => 'multiple_choice',
                    'instruction' => null,
                    'question' => sprintf('Question for lesson %d?', $lessonPosition),
                    'choices' => [$answer, 'option-b', 'option-c'],
                    'correctAnswer' => [$answer],
                    'explanation' => 'Explication pédagogique.',
                    'position' => $exercisePosition,
                ];
            }

            $lessons[] = [
                'title' => sprintf('Leçon %d', $lessonPosition),
                'introduction' => null,
                'content' => 'Contenu de la leçon.',
                'examples' => null,
                'summary' => 'Résumé de la leçon.',
                'position' => $lessonPosition,
                'exercises' => $exercises,
            ];
        }

        $generatedJson = json_encode([
            'course' => ['title' => 'Cours généré', 'description' => 'Description du cours.'],
            'lessons' => $lessons,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->installGeneratedText($generatedJson);
    }

    private function installGeneratedText(string $generatedText): void
    {
        $responseBody = json_encode([
            'candidates' => [[
                'finishReason' => 'STOP',
                'content' => [
                    'role' => 'model',
                    'parts' => [['text' => $generatedText]],
                ],
            ]],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        static::getContainer()->set(
            GeminiContentGenerator::class,
            new GeminiContentGenerator(
                new MockHttpClient(new MockResponse($responseBody)),
                'test-api-key',
                'test-model'
            )
        );
    }

    private function installProviderError(int $statusCode, string $responseBody): void
    {
        static::getContainer()->set(
            GeminiContentGenerator::class,
            new GeminiContentGenerator(
                new MockHttpClient(new MockResponse($responseBody, ['http_code' => $statusCode])),
                'diagnostic-test-api-key',
                'test-model'
            )
        );
    }

    private function installUnexpectedFailure(): void
    {
        $httpClient = new MockHttpClient(static function (): never {
            throw new \LogicException('PRIVATE_UNEXPECTED_EXCEPTION_MARKER');
        });
        static::getContainer()->set(
            GeminiContentGenerator::class,
            new GeminiContentGenerator($httpClient, 'diagnostic-test-api-key', 'test-model')
        );
    }

    private function loginAsAdministrator(): void
    {
        $crawler = $this->client->request('GET', '/login');
        $this->client->submit($crawler->selectButton('Se connecter')->form([
            '_username' => self::TEST_USERNAME,
            '_password' => self::TEST_PASSWORD,
        ]));

        self::assertResponseRedirects('/');
    }

    private function createSubject(EntityManagerInterface $entityManager, string $name, string $slug): Subject
    {
        $domain = (new LearningDomain())->setName('Langues')->setSlug('languages');
        $subject = (new Subject())->setName($name)->setSlug($slug)->setIsActive(true);
        $subject->setLearningDomain($domain);
        $entityManager->persist($domain);
        $entityManager->flush();

        return $subject;
    }

    private function subjectId(): int
    {
        $subject = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Subject::class)
            ->findOneBy(['name' => 'Anglais']);

        self::assertInstanceOf(Subject::class, $subject);
        self::assertNotNull($subject->getId());

        return $subject->getId();
    }

    private function setEnvironmentVariable(string $name, string $value): void
    {
        $this->originalEnvironment[$name] = [
            'server_exists' => array_key_exists($name, $_SERVER),
            'server' => $_SERVER[$name] ?? null,
            'env_exists' => array_key_exists($name, $_ENV),
            'env' => $_ENV[$name] ?? null,
            'process' => getenv($name),
        ];

        $_SERVER[$name] = $value;
        $_ENV[$name] = $value;
        putenv($name.'='.$value);
    }
}
