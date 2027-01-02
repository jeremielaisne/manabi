<?php

namespace App\Tests\Controller;

use App\AI\GeminiContentGenerator;
use App\AI\GeminiUsageTracker;
use App\Entity\Course;
use App\Entity\LearningDomain;
use App\Entity\Lesson;
use App\Entity\Subject;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

final class LessonGenerationControllerTest extends WebTestCase
{
    private const TEST_USERNAME = 'lesson-generation-admin';
    private const TEST_PASSWORD = 'test-password-lesson-generation';

    private KernelBrowser $client;
    private Subject $subject;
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

        $domain = (new LearningDomain())->setName('Langues')->setSlug('langues');
        $this->subject = (new Subject())->setName('Anglais')->setSlug('anglais')->setIsActive(true);
        $this->subject->setLearningDomain($domain);
        $entityManager->persist($domain);
        $entityManager->persist($this->subject);
        $entityManager->flush();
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

    public function testAdminFormContainsOnlySingleLessonParameters(): void
    {
        $this->loginAsAdministrator();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Configurer la leçon');
        self::assertSelectorExists('form[name="lesson_generation_parameters"]');
        self::assertSelectorExists('select[name="lesson_generation_parameters[subject]"]');
        self::assertSelectorExists('input[name="lesson_generation_parameters[theme]"]');
        self::assertSelectorExists('select[name="lesson_generation_parameters[level]"]');
        foreach (['beginner', 'intermediate', 'advanced'] as $level) {
            self::assertSelectorExists(sprintf('select[name="lesson_generation_parameters[level]"] option[value="%s"]', $level));
        }
        self::assertSelectorNotExists('[name*="lessonCount"]');
        self::assertSelectorNotExists('[name*="exercisesPerLesson"]');
        self::assertSelectorNotExists('[name*="exercise"]');
        self::assertSelectorTextContains(
            sprintf('select[name="lesson_generation_parameters[subject]"] option[value="%d"]', $this->subject->getId()),
            'Anglais'
        );
    }

    public function testDailyGeminiLimitIsShownAsATranslatedErrorWithoutSendingARequest(): void
    {
        $this->loginAsAdministrator();
        $usageTracker = static::getContainer()->get(GeminiUsageTracker::class);
        for ($call = 0; $call < 20; ++$call) {
            $usageTracker->recordCallOrFail();
        }

        $this->installGeneratedResponse();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');
        $form = $crawler->selectButton('Générer la leçon')->form([
            'lesson_generation_parameters[subject]' => (string) $this->subject->getId(),
            'lesson_generation_parameters[theme]' => 'Le prétérit',
            'lesson_generation_parameters[level]' => 'beginner',
        ]);
        $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(
            '[role="alert"]',
            'La limite quotidienne de 20 appels Gemini est atteinte. Réessayez demain.'
        );
        self::assertSame(0, $this->providerRequestCount);
        self::assertSame(20, $usageTracker->getTodayCallCount());
    }

    public function testGeneratedLessonCanBeReviewedAndSavedIntoTheOnlyExistingCourse(): void
    {
        $course = $this->createCourse('Cours existant', 'anglais-existant');
        $preview = $this->generatePreview();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Modifier la leçon générée');
        self::assertSelectorTextContains('[role="status"]', 'La leçon n’est pas encore enregistrée.');
        self::assertSame('Le présent simple', $preview->filter('input[name="generated_lesson_edit[title]"]')->attr('value'));
        self::assertSelectorNotExists('[name*="exercise"]');
        self::assertSame(1, $this->providerRequestCount);

        $form = $preview->selectButton('Valider et enregistrer la leçon')->form();
        $form['generated_lesson_edit[title]'] = 'Le présent simple révisé';
        $form['generated_lesson_edit[content]'] = 'Contenu révisé.';
        $this->client->submit($form);

        self::assertResponseRedirects('/english/lesson/1');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $lesson = $entityManager->getRepository(Lesson::class)->findOneBy(['title' => 'Le présent simple révisé']);
        self::assertInstanceOf(Lesson::class, $lesson);
        self::assertSame($course->getId(), $lesson->getCourse()?->getId());
        self::assertSame('Contenu révisé.', $lesson->getContent());
        self::assertSame(1, $lesson->getPosition());
        self::assertInstanceOf(\DateTimeImmutable::class, $lesson->getCreatedAt());
        self::assertInstanceOf(\DateTimeImmutable::class, $lesson->getUpdatedAt());
        self::assertSame(self::TEST_USERNAME, $lesson->getCreatedBy());
        self::assertSame(self::TEST_USERNAME, $lesson->getUpdatedBy());
        self::assertSame(0, $entityManager->getRepository(\App\Entity\Exercise::class)->count([]));
    }

    public function testCreatesARequiredCourseContainerOnlyWhenTheLessonIsSaved(): void
    {
        $this->loginAsAdministrator();
        $this->installGeneratedResponse();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');
        $form = $crawler->selectButton('Générer la leçon')->form([
            'lesson_generation_parameters[subject]' => (string) $this->subject->getId(),
            'lesson_generation_parameters[theme]' => 'Le prétérit',
            'lesson_generation_parameters[level]' => 'intermediate',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/lesson-generation/preview');

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(0, $entityManager->getRepository(Course::class)->count([]));
        $preview = $this->client->followRedirect();
        $this->client->submit($preview->selectButton('Valider et enregistrer la leçon')->form());

        self::assertResponseRedirects('/english/lesson/1');
        $course = $entityManager->getRepository(Course::class)->findOneBy(['subject' => $this->subject]);
        self::assertInstanceOf(Course::class, $course);
        self::assertSame('Leçons générées', $course->getTitle());
        self::assertSame('generated-lessons-anglais', $course->getSlug());
        self::assertSame($course->getId(), $entityManager->getRepository(Lesson::class)->findOneBy([])?->getCourse()?->getId());
    }

    public function testRequiresCourseSelectionWhenTheSubjectHasMultipleCourses(): void
    {
        $this->createCourse('Grammaire', 'anglais-grammaire', 1);
        $this->createCourse('Conjugaison', 'anglais-conjugaison', 2);
        $preview = $this->generatePreview();
        self::assertCount(3, $preview->filter('select[name="generated_lesson_edit[course]"] option'));

        $this->client->submit($preview->selectButton('Valider et enregistrer la leçon')->form());
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.lesson-generation-edit-form', 'Sélectionne le cours auquel rattacher cette leçon.');

        $crawler = $this->client->getCrawler();
        $form = $crawler->selectButton('Valider et enregistrer la leçon')->form();
        $form['generated_lesson_edit[course]'] = '2';
        $this->client->submit($form);

        self::assertResponseRedirects('/english/lesson/1');
        $lesson = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Lesson::class)->findOneBy(['title' => 'Le présent simple']);
        self::assertInstanceOf(Lesson::class, $lesson);
        self::assertSame('Conjugaison', $lesson->getCourse()?->getTitle());
    }

    public function testOldCourseGenerationAndManualCreationUrlsAreUnavailable(): void
    {
        $this->loginAsAdministrator();

        foreach ([
            '/admin/course-generation',
            '/admin/course-generation/preview',
            '/courses/new',
            '/lessons/new',
            '/exercises/new',
        ] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(404, sprintf('Expected "%s" to be unavailable.', $path));
        }
    }

    private function generatePreview(): Crawler
    {
        $this->loginAsAdministrator();
        $this->installGeneratedResponse();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');
        $form = $crawler->selectButton('Générer la leçon')->form([
            'lesson_generation_parameters[subject]' => (string) $this->subject->getId(),
            'lesson_generation_parameters[theme]' => 'Le présent simple',
            'lesson_generation_parameters[level]' => 'beginner',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/lesson-generation/preview');

        return $this->client->followRedirect();
    }

    private function loginAsAdministrator(): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => self::TEST_USERNAME,
            '_password' => self::TEST_PASSWORD,
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }

    private function createCourse(string $title, string $slug, int $position = 1): Course
    {
        $course = (new Course())->setTitle($title)->setSlug($slug)->setPosition($position);
        $course->setSubject($this->subject);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($course);
        $entityManager->flush();

        return $course;
    }

    private function installGeneratedResponse(): void
    {
        $this->providerRequestCount = 0;
        $json = json_encode([
            'lesson' => [
                'title' => 'Le présent simple',
                'introduction' => 'Une introduction.',
                'content' => 'Un contenu de leçon.',
                'examples' => 'Un exemple.',
                'summary' => 'À retenir.',
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $responseBody = json_encode([
            'candidates' => [[
                'finishReason' => 'STOP',
                'content' => ['parts' => [['text' => $json]]],
            ]],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        static::getContainer()->set(
            GeminiContentGenerator::class,
            new GeminiContentGenerator(new MockHttpClient(function () use ($responseBody): MockResponse {
                ++$this->providerRequestCount;

                return new MockResponse($responseBody);
            }), 'test-key', 'test-model', static::getContainer()->get(TranslatorInterface::class),
                'https://generativelanguage.googleapis.com/v1beta/models/', 180, 240, 2_565_536, 65_536, 8_000,
                static::getContainer()->get(GeminiUsageTracker::class))
        );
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
