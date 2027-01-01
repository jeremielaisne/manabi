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
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CourseGenerationControllerTest extends WebTestCase
{
    private const TEST_USERNAME = 'course-generation-test-admin';
    private const TEST_PASSWORD = 'test-password-only-for-course-generation';

    private KernelBrowser $client;

    private int $providerRequestCount = 0;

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
        $crawler = $this->generateCoursePreview();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Modifier le cours généré');
        self::assertSelectorTextContains('[role="status"]', 'Le cours et son contenu ne sont pas enregistrés');
        self::assertCount(5, $crawler->filter('.course-preview-lesson'));
        self::assertCount(15, $crawler->filter('.course-preview-exercise'));
        self::assertSame('Cours généré', $crawler->filter('input[name="generated_course_edit[title]"]')->attr('value'));
        self::assertSame('Description du cours.', $crawler->filter('textarea[name="generated_course_edit[description]"]')->text());
        self::assertSame('Leçon 1', $crawler->filter('input[name="generated_course_edit[lessons][0][title]"]')->attr('value'));
        self::assertSame('Contenu de la leçon.', $crawler->filter('textarea[name="generated_course_edit[lessons][0][content]"]')->text());
        self::assertSame('Question for lesson 1?', $crawler->filter('input[name="generated_course_edit[lessons][0][exercises][0][question]"]')->attr('value'));
        self::assertSame('answer-1', $crawler->filter('input[name="generated_course_edit[lessons][0][exercises][0][choices][0]"]')->attr('value'));
        self::assertSame('answer-1', $crawler->filter('input[name="generated_course_edit[lessons][0][exercises][0][correctAnswer]"]')->attr('value'));
        self::assertSame(1, $this->providerRequestCount);
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));

        $this->client->click($crawler->selectLink('Retour au formulaire de génération')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[name="course_generation_parameters"]');
        self::assertSelectorNotExists('.course-preview');
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));
    }

    public function testEditsAreRetainedInTheServerSideDraftWithoutCallingGeminiAgain(): void
    {
        $crawler = $this->generateCoursePreview();
        $form = $crawler->selectButton('Mettre à jour la prévisualisation')->form();
        $form['generated_course_edit[title]'] = 'Cours modifié';
        $form['generated_course_edit[description]'] = 'Description modifiée.';
        $form['generated_course_edit[lessons][0][title]'] = 'Leçon modifiée';
        $form['generated_course_edit[lessons][0][introduction]'] = 'Introduction modifiée.';
        $form['generated_course_edit[lessons][0][content]'] = 'Contenu modifié.';
        $form['generated_course_edit[lessons][0][examples]'] = 'Exemples modifiés.';
        $form['generated_course_edit[lessons][0][summary]'] = 'Résumé modifié.';
        $form['generated_course_edit[lessons][0][exercises][0][title]'] = 'Exercice modifié';
        $form['generated_course_edit[lessons][0][exercises][0][instruction]'] = 'Consigne modifiée.';
        $form['generated_course_edit[lessons][0][exercises][0][question]'] = 'Question modifiée ?';
        $form['generated_course_edit[lessons][0][exercises][0][choices][0]'] = 'Réponse modifiée';
        $form['generated_course_edit[lessons][0][exercises][0][correctAnswer]'] = 'Réponse modifiée';
        $form['generated_course_edit[lessons][0][exercises][0][explanation]'] = 'Explication modifiée.';

        $this->client->submit($form);

        self::assertResponseRedirects('/admin/course-generation/preview');
        $crawler = $this->client->followRedirect();
        self::assertSame('Cours modifié', $crawler->filter('input[name="generated_course_edit[title]"]')->attr('value'));
        self::assertSame('Description modifiée.', $crawler->filter('textarea[name="generated_course_edit[description]"]')->text());
        self::assertSame('Leçon modifiée', $crawler->filter('input[name="generated_course_edit[lessons][0][title]"]')->attr('value'));
        self::assertSame('Introduction modifiée.', $crawler->filter('textarea[name="generated_course_edit[lessons][0][introduction]"]')->text());
        self::assertSame('Contenu modifié.', $crawler->filter('textarea[name="generated_course_edit[lessons][0][content]"]')->text());
        self::assertSame('Exemples modifiés.', $crawler->filter('textarea[name="generated_course_edit[lessons][0][examples]"]')->text());
        self::assertSame('Résumé modifié.', $crawler->filter('textarea[name="generated_course_edit[lessons][0][summary]"]')->text());
        self::assertSame('Exercice modifié', $crawler->filter('input[name="generated_course_edit[lessons][0][exercises][0][title]"]')->attr('value'));
        self::assertSame('Consigne modifiée.', $crawler->filter('input[name="generated_course_edit[lessons][0][exercises][0][instruction]"]')->attr('value'));
        self::assertSame('Question modifiée ?', $crawler->filter('input[name="generated_course_edit[lessons][0][exercises][0][question]"]')->attr('value'));
        self::assertSame('Réponse modifiée', $crawler->filter('input[name="generated_course_edit[lessons][0][exercises][0][choices][0]"]')->attr('value'));
        self::assertSame('Réponse modifiée', $crawler->filter('input[name="generated_course_edit[lessons][0][exercises][0][correctAnswer]"]')->attr('value'));
        self::assertSame('Explication modifiée.', $crawler->filter('input[name="generated_course_edit[lessons][0][exercises][0][explanation]"]')->attr('value'));
        self::assertSame(1, $this->providerRequestCount);
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));

        $draft = $this->client->getRequest()->getSession()->get('course_generation.preview');
        self::assertIsArray($draft);
        self::assertSame('Cours modifié', $draft['data']['course']['title']);
        self::assertSame('Réponse modifiée', $draft['data']['lessons'][0]['exercises'][0]['correctAnswer'][0]);
        array_walk_recursive($draft['data'], static function (mixed $value): void {
            self::assertFalse(is_object($value), 'The session draft must not contain entity objects.');
        });
    }

    public function testInvalidEditedContentIsRejectedWithoutReplacingTheDraft(): void
    {
        $crawler = $this->generateCoursePreview();
        $form = $crawler->selectButton('Mettre à jour la prévisualisation')->form();
        $form['generated_course_edit[title]'] = 'Titre qui ne doit pas être conservé';
        $form['generated_course_edit[lessons][0][exercises][0][choices][1]'] = 'answer-1';

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.course-generation-edit-form ul', 'ne peut pas contenir de doublon');
        self::assertSame(1, $this->providerRequestCount);
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));

        $draft = $this->client->getRequest()->getSession()->get('course_generation.preview');
        self::assertIsArray($draft);
        self::assertSame('Cours généré', $draft['data']['course']['title']);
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
        $this->providerRequestCount = 0;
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
                new MockHttpClient(function () use ($responseBody): MockResponse {
                    ++$this->providerRequestCount;

                    return new MockResponse($responseBody);
                }),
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

    private function generateCoursePreview(): Crawler
    {
        $this->installGeneratedResponse();
        $this->loginAsAdministrator();
        $crawler = $this->client->request('GET', '/admin/course-generation');
        $form = $crawler->selectButton('Générer le cours')->form([
            'course_generation_parameters[subject]' => (string) $this->subjectId(),
            'course_generation_parameters[theme]' => 'Le prétérit',
            'course_generation_parameters[level]' => 'beginner',
            'course_generation_parameters[lessonCount]' => '5',
            'course_generation_parameters[exercisesPerLesson]' => '3',
        ]);

        $this->client->submit($form);

        self::assertResponseRedirects('/admin/course-generation/preview');

        return $this->client->followRedirect();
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
