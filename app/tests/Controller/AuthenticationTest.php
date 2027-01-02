<?php

namespace App\Tests\Controller;

use App\AI\GeminiUsageTracker;
use App\Entity\Course;
use App\Entity\Exercise;
use App\Entity\LearningDomain;
use App\Entity\Lesson;
use App\Entity\Subject;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AuthenticationTest extends WebTestCase
{
    private const TEST_USERNAME = 'manabi-test-admin';
    private const TEST_PASSWORD = 'test-password-only-for-automated-tests';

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

    public function testLoginPageIsPublicAndIncludesCsrfProtection(): void
    {
        $crawler = $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="_csrf_token"]');
        self::assertSelectorExists('input[name="_username"]');
        self::assertSelectorExists('input[name="_password"]');
        self::assertNotSame('', (string) $crawler->filter('input[name="_csrf_token"]')->attr('value'));
    }

    public function testAnonymousVisitorIsRedirectedToLogin(): void
    {
        foreach ([
            '/',
            '/subjects',
            '/courses',
            '/lessons',
            '/exercises',
            '/admin/lesson-generation',
            '/admin/exercise-generation',
            '/admin/lesson-generation/preview',
        ] as $path) {
            $this->client->request('GET', $path);

            self::assertResponseRedirects('/login');
        }
    }

    public function testValidCredentialsAuthenticateTheAdministrator(): void
    {
        $this->submitLogin(self::TEST_USERNAME, self::TEST_PASSWORD);

        self::assertResponseRedirects('/');

        $this->client->request('GET', '/login');

        self::assertResponseRedirects('/');
    }

    public function testDashboardShowsPersistedGeminiUsageInTheSelectedLanguage(): void
    {
        $this->submitLogin(self::TEST_USERNAME, self::TEST_PASSWORD);
        $usageTracker = static::getContainer()->get(GeminiUsageTracker::class);
        for ($call = 0; $call < 7; ++$call) {
            $usageTracker->recordCallOrFail();
        }

        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-gemini-daily-usage]', '7 / 20 appels utilisés');
        self::assertSelectorTextContains('[data-gemini-daily-usage]', '13 appels restants');
        self::assertSelectorExists('progress[max="20"][value="7"]');

        $csrfToken = $crawler->filter('form.locale-switch input[name="_token"]')->attr('value');
        $this->client->request('POST', '/locale', [
            '_token' => $csrfToken,
            'locale' => 'en',
            'return_to' => '/',
        ]);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-gemini-daily-usage]', '7 / 20 calls used');
        self::assertSelectorTextContains('[data-gemini-daily-usage]', '13 calls remaining');
    }

    public function testInvalidCredentialsShowAGenericMessage(): void
    {
        $this->submitLogin(self::TEST_USERNAME, 'incorrect-password');
        self::assertResponseRedirects('/login');

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'Identifiant ou mot de passe incorrect.');
        self::assertSelectorTextNotContains('[role="alert"]', self::TEST_USERNAME);
    }

    public function testLocaleSwitchPersistsInSessionWithoutChangingTheCurrentUrl(): void
    {
        $crawler = $this->client->request('GET', '/login');
        $csrfToken = $crawler->filter('form.locale-switch input[name="_token"]')->attr('value');
        self::assertNotSame('', $csrfToken);

        $this->client->request('POST', '/locale', [
            '_token' => $csrfToken,
            'locale' => 'en',
            'return_to' => '/login',
        ]);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSame('en', $this->client->getCrawler()->filter('html')->attr('lang'));
        self::assertSelectorTextContains('h1', 'Sign in');

        $this->submitLogin(self::TEST_USERNAME, self::TEST_PASSWORD);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSame('en', $this->client->getCrawler()->filter('html')->attr('lang'));
        self::assertSelectorTextContains('h1', 'Welcome to Manabi');

        $crawler = $this->client->request('GET', '/admin/lesson-generation');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Configure the lesson');
        self::assertSelectorTextContains('form[name="lesson_generation_parameters"]', 'Subject');
        self::assertSelectorTextContains('form[name="lesson_generation_parameters"]', 'Level');
        self::assertSelectorTextContains('form[name="lesson_generation_parameters"]', 'Generate the lesson');
        $csrfToken = $crawler->filter('form.locale-switch input[name="_token"]')->attr('value');

        $this->client->request('POST', '/locale', [
            '_token' => $csrfToken,
            'locale' => 'fr',
            'return_to' => '/admin/lesson-generation',
        ]);

        self::assertResponseRedirects('/admin/lesson-generation');
        $this->client->followRedirect();
        self::assertSame('fr', $this->client->getCrawler()->filter('html')->attr('lang'));
        self::assertSelectorTextContains('h1', 'Configurer la leçon');
    }

    public function testLocaleSwitchRejectsExternalReturnPaths(): void
    {
        $crawler = $this->client->request('GET', '/login');
        $csrfToken = $crawler->filter('form.locale-switch input[name="_token"]')->attr('value');

        $this->client->request('POST', '/locale', [
            '_token' => $csrfToken,
            'locale' => 'en',
            'return_to' => 'https://example.com',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testLogoutInvalidatesTheSessionAndProtectsCrudRoutesAgain(): void
    {
        $this->submitLogin(self::TEST_USERNAME, self::TEST_PASSWORD);
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('details.account-dropdown');
        self::assertSelectorTextContains('details.account-dropdown', 'Mon compte');
        self::assertSelectorTextContains('.account-dropdown-menu', 'Mon espace Administrateur');
        self::assertSelectorExists('.account-dropdown-menu hr');
        $logoutToken = $this->client->getCrawler()->filter('form[action="/logout"] input[name="_csrf_token"]')->attr('value');
        self::assertNotSame('', $logoutToken);

        $this->client->request('POST', '/logout', ['_csrf_token' => $logoutToken]);

        self::assertResponseRedirects('/login');

        $this->client->request('GET', '/subjects');

        self::assertResponseRedirects('/login');
    }

    public function testCrudDeleteStillRequiresItsCsrfToken(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $domain = (new LearningDomain())->setName('Langues')->setSlug('langues');
        $subject = (new Subject())->setName('Anglais')->setSlug('anglais')->setIsActive(true);
        $subject->setLearningDomain($domain);
        $entityManager->persist($domain);
        $entityManager->flush();
        self::assertNotNull($subject->getId());

        $this->submitLogin(self::TEST_USERNAME, self::TEST_PASSWORD);
        $this->client->request('POST', '/subjects/'.$subject->getId());

        self::assertResponseRedirects('/subjects');
        self::assertNotNull($entityManager->find(Subject::class, $subject->getId()));
    }

    public function testExercisePageDoesNotExposeTheCorrectAnswerOrExplanation(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $domain = (new LearningDomain())->setName('Langues')->setSlug('langues');
        $subject = (new Subject())->setName('Anglais')->setSlug('anglais')->setIsActive(true);
        $subject->setLearningDomain($domain);
        $course = (new Course())->setTitle('Basics')->setSlug('basics')->setPosition(1);
        $course->setSubject($subject);
        $lesson = (new Lesson())->setTitle('Greetings')->setSlug('greetings')->setPosition(1);
        $lesson->setCourse($course);
        $exercise = (new Exercise())
            ->setTitle('Choose a color')
            ->setType('choice')
            ->setPosition(1)
            ->setChoices(['red', 'blue'])
            ->setCorrectAnswer(['red'])
            ->setExplanation('This explanation must remain on the server until a correct answer.');
        $exercise->setLesson($lesson);
        $entityManager->persist($domain);
        $entityManager->flush();
        self::assertNotNull($exercise->getId());

        $this->submitLogin(self::TEST_USERNAME, self::TEST_PASSWORD);
        $this->client->request('GET', '/english/exercise/'.$exercise->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-exercise-check-url-value]');
        self::assertSelectorExists('[data-exercise-csrf-token-value]');
        self::assertStringNotContainsString('This explanation must remain on the server', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('data-exercise-correct-answer-value', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('data-exercise-explanation-value', (string) $this->client->getResponse()->getContent());
    }

    public function testAuthenticatedAdministratorCanAccessCrudPages(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $domain = (new LearningDomain())->setName('Langues')->setSlug('langues');
        $subject = (new Subject())->setName('Anglais')->setSlug('anglais')->setIsActive(true);
        $subject->setLearningDomain($domain);
        $course = (new Course())->setTitle('Basics')->setSlug('basics')->setPosition(1);
        $course->setSubject($subject);
        $lesson = (new Lesson())->setTitle('Greetings')->setSlug('greetings')->setPosition(1);
        $lesson->setCourse($course);
        $exercise = (new Exercise())->setTitle('Hello')->setType('choice')->setPosition(1);
        $exercise->setLesson($lesson);
        $entityManager->persist($domain);
        $entityManager->flush();

        $this->submitLogin(self::TEST_USERNAME, self::TEST_PASSWORD);

        $this->client->request('GET', '/');

        self::assertSelectorExists('nav[aria-label="Navigation principale"]');
        self::assertSelectorNotExists('nav a[href="/subjects"]');
        self::assertSelectorNotExists('nav a[href="/courses"]');
        self::assertSelectorNotExists('nav a[href="/lessons"]');
        self::assertSelectorNotExists('nav a[href="/exercises"]');
        self::assertSelectorExists('nav a[href="/admin/lesson-generation"]');
        self::assertSelectorExists('nav a[href="/admin/exercise-generation"]');
        self::assertCount(2, $this->client->getCrawler()->filter('section[aria-labelledby="administration-navigation-label"] a'));

        $crudPaths = [
            '/',
            '/subjects', '/subjects/new', '/subjects/'.$subject->getId().'/edit',
            '/courses', '/courses/new', '/courses/'.$course->getId().'/edit',
            '/lessons', '/english/lesson/'.$lesson->getId(), '/english/lesson/'.$lesson->getId().'/edit',
            '/exercises', '/english/exercise/'.$exercise->getId(), '/english/exercise/'.$exercise->getId().'/edit',
            '/admin/lesson-generation', '/admin/exercise-generation',
        ];

        foreach ($crudPaths as $path) {
            $this->client->request('GET', $path);

            self::assertResponseIsSuccessful(sprintf('Expected an authenticated success for "%s".', $path));
        }

        $this->client->request('GET', '/english/lesson/'.$lesson->getId());
        self::assertSelectorNotExists('a[href^="/exercises/new"]');

        $this->client->request('GET', '/admin/exercise-generation');
        self::assertSelectorTextContains('h1', 'Générer un exercice');
        self::assertSelectorTextContains('.lesson-section', 'La génération IA d’un exercice autonome n’est pas encore disponible.');
    }

    public function testManualLessonAndExerciseCreationPagesAreUnavailable(): void
    {
        $this->submitLogin(self::TEST_USERNAME, self::TEST_PASSWORD);

        foreach (['/lessons/new', '/exercises/new'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(404, sprintf('Expected "%s" not to expose a manual creation page.', $path));
        }
    }

    private function submitLogin(string $username, string $password): void
    {
        $crawler = $this->client->request('GET', '/login');
        $csrfToken = $crawler->filter('input[name="_csrf_token"]')->attr('value');

        $this->client->request('POST', '/login', [
            '_username' => $username,
            '_password' => $password,
            '_csrf_token' => $csrfToken,
        ]);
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
