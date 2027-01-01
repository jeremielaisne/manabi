<?php

namespace App\Tests\Controller;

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
            '/subject',
            '/course',
            '/lesson',
            '/exercise',
            '/admin/course-generation',
            '/admin/course-generation/preview',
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

    public function testInvalidCredentialsShowAGenericMessage(): void
    {
        $this->submitLogin(self::TEST_USERNAME, 'incorrect-password');
        self::assertResponseRedirects('/login');

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'Identifiant ou mot de passe incorrect.');
        self::assertSelectorTextNotContains('[role="alert"]', self::TEST_USERNAME);
    }

    public function testLogoutInvalidatesTheSessionAndProtectsCrudRoutesAgain(): void
    {
        $this->submitLogin(self::TEST_USERNAME, self::TEST_PASSWORD);
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $logoutToken = $this->client->getCrawler()->filter('form[action="/logout"] input[name="_csrf_token"]')->attr('value');
        self::assertNotSame('', $logoutToken);

        $this->client->request('POST', '/logout', ['_csrf_token' => $logoutToken]);

        self::assertResponseRedirects('/login');

        $this->client->request('GET', '/subject');

        self::assertResponseRedirects('/login');
    }

    public function testCrudDeleteStillRequiresItsCsrfToken(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $domain = (new LearningDomain())->setName('Languages')->setSlug('languages');
        $subject = (new Subject())->setName('English')->setSlug('english')->setIsActive(true);
        $subject->setLearningDomain($domain);
        $entityManager->persist($domain);
        $entityManager->flush();
        self::assertNotNull($subject->getId());

        $this->submitLogin(self::TEST_USERNAME, self::TEST_PASSWORD);
        $this->client->request('POST', '/subject/'.$subject->getId());

        self::assertResponseRedirects('/subject');
        self::assertNotNull($entityManager->find(Subject::class, $subject->getId()));
    }

    public function testExercisePageDoesNotExposeTheCorrectAnswerOrExplanation(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $domain = (new LearningDomain())->setName('Languages')->setSlug('languages');
        $subject = (new Subject())->setName('English')->setSlug('english')->setIsActive(true);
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
        $this->client->request('GET', '/exercise/'.$exercise->getId());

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
        $domain = (new LearningDomain())->setName('Languages')->setSlug('languages');
        $subject = (new Subject())->setName('English')->setSlug('english')->setIsActive(true);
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
        self::assertSelectorExists('nav a[href="/subject"]');
        self::assertSelectorExists('nav a[href="/course"]');
        self::assertSelectorExists('nav a[href="/lesson"]');
        self::assertSelectorExists('nav a[href="/exercise"]');
        self::assertSelectorExists('nav a[href="/admin/course-generation"]');

        $crudPaths = [
            '/',
            '/subject', '/subject/new', '/subject/'.$subject->getId(), '/subject/'.$subject->getId().'/edit',
            '/course', '/course/new', '/course/'.$course->getId(), '/course/'.$course->getId().'/edit',
            '/lesson', '/lesson/new', '/lesson/'.$lesson->getId(), '/lesson/'.$lesson->getId().'/edit',
            '/exercise', '/exercise/new?lesson='.$lesson->getId(), '/exercise/'.$exercise->getId(), '/exercise/'.$exercise->getId().'/edit',
            '/admin/course-generation',
        ];

        foreach ($crudPaths as $path) {
            $this->client->request('GET', $path);

            self::assertResponseIsSuccessful(sprintf('Expected an authenticated success for "%s".', $path));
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
