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
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

final class EntityAuditMetadataTest extends WebTestCase
{
    private const TEST_USERNAME = 'audit-test-admin';
    private const TEST_PASSWORD = 'test-password-audit';

    private KernelBrowser $client;
    private MockClock $clock;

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
        $this->clock = new MockClock('2027-01-02 10:00:00+00:00');
        static::getContainer()->set(ClockInterface::class, $this->clock);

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

    public function testAuthenticatedAdminIsRecordedForLessonAndExerciseCreationAndModification(): void
    {
        $this->loginAsAdministrator();
        [$lesson, $exercise] = $this->createLessonAndExercise();

        $lessonCreatedAt = $lesson->getCreatedAt();
        $exerciseCreatedAt = $exercise->getCreatedAt();
        self::assertInstanceOf(\DateTimeImmutable::class, $lessonCreatedAt);
        self::assertInstanceOf(\DateTimeImmutable::class, $exerciseCreatedAt);
        $lessonId = $lesson->getId();
        $exerciseId = $exercise->getId();
        self::assertNotNull($lessonId);
        self::assertNotNull($exerciseId);
        self::assertSame(self::TEST_USERNAME, $lesson->getCreatedBy());
        self::assertSame(self::TEST_USERNAME, $lesson->getUpdatedBy());
        self::assertSame(self::TEST_USERNAME, $exercise->getCreatedBy());
        self::assertSame(self::TEST_USERNAME, $exercise->getUpdatedBy());
        self::assertSame($lessonCreatedAt, $lesson->getUpdatedAt());
        self::assertSame($exerciseCreatedAt, $exercise->getUpdatedAt());

        $this->clock->modify('+1 minute');
        $lesson->setTitle('Updated lesson');
        $exercise->setTitle('Updated exercise');
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->flush();
        $entityManager->clear();

        $lesson = $entityManager->find(Lesson::class, $lessonId);
        $exercise = $entityManager->find(Exercise::class, $exerciseId);
        self::assertInstanceOf(Lesson::class, $lesson);
        self::assertInstanceOf(Exercise::class, $exercise);

        self::assertEquals($lessonCreatedAt, $lesson->getCreatedAt());
        self::assertEquals($exerciseCreatedAt, $exercise->getCreatedAt());
        self::assertGreaterThan($lessonCreatedAt, $lesson->getUpdatedAt());
        self::assertGreaterThan($exerciseCreatedAt, $exercise->getUpdatedAt());
        self::assertSame(self::TEST_USERNAME, $lesson->getCreatedBy());
        self::assertSame(self::TEST_USERNAME, $lesson->getUpdatedBy());
        self::assertSame(self::TEST_USERNAME, $exercise->getCreatedBy());
        self::assertSame(self::TEST_USERNAME, $exercise->getUpdatedBy());
    }

    public function testUnauthenticatedPersistenceDoesNotInventAnAuthor(): void
    {
        [$lesson, $exercise] = $this->createLessonAndExercise();

        self::assertInstanceOf(\DateTimeImmutable::class, $lesson->getCreatedAt());
        self::assertInstanceOf(\DateTimeImmutable::class, $exercise->getCreatedAt());
        self::assertNull($lesson->getCreatedBy());
        self::assertNull($lesson->getUpdatedBy());
        self::assertNull($exercise->getCreatedBy());
        self::assertNull($exercise->getUpdatedBy());

        $lessonCreatedAt = $lesson->getCreatedAt();
        $exerciseCreatedAt = $exercise->getCreatedAt();
        $this->clock->modify('+1 minute');
        $lesson->setTitle('Updated lesson');
        $exercise->setTitle('Updated exercise');
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertSame($lessonCreatedAt, $lesson->getCreatedAt());
        self::assertSame($exerciseCreatedAt, $exercise->getCreatedAt());
        self::assertGreaterThan($lessonCreatedAt, $lesson->getUpdatedAt());
        self::assertGreaterThan($exerciseCreatedAt, $exercise->getUpdatedAt());
        self::assertNull($lesson->getUpdatedBy());
        self::assertNull($exercise->getUpdatedBy());
    }

    /**
     * @return array{Lesson, Exercise}
     */
    private function createLessonAndExercise(): array
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $domain = (new LearningDomain())->setName('Languages')->setSlug('languages');
        $subject = (new Subject())->setName('English')->setSlug('english')->setIsActive(true);
        $subject->setLearningDomain($domain);
        $course = (new Course())->setTitle('Basics')->setSlug('basics')->setPosition(1);
        $course->setSubject($subject);
        $lesson = (new Lesson())->setTitle('First lesson')->setSlug('first-lesson')->setPosition(1);
        $lesson->setCourse($course);
        $entityManager->persist($domain);
        $entityManager->flush();

        $exercise = (new Exercise())->setTitle('First exercise')->setType('choice')->setPosition(1);
        $exercise->setLesson($lesson);
        $entityManager->persist($exercise);
        $entityManager->flush();

        return [$lesson, $exercise];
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
