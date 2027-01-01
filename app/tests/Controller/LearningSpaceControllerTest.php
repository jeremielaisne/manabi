<?php

namespace App\Tests\Controller;

use App\Entity\Course;
use App\Entity\LearningDomain;
use App\Entity\Subject;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LearningSpaceControllerTest extends WebTestCase
{
    private const TEST_USERNAME = 'learning-space-test-admin';
    private const TEST_PASSWORD = 'test-password-only-for-learning-space';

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

        $domains = [];
        foreach ([
            'anglais' => ['Anglais', 'Langues', 'langues', 'Cours anglais'],
            'japonais' => ['Japonais', 'Langues', 'langues', 'Cours japonais'],
            'echecs' => ['Échecs', 'Jeux', 'jeux', 'Cours échecs'],
            'solfege' => ['Solfège', 'Musique', 'musique', 'Cours solfège'],
        ] as $slug => [$subjectName, $domainName, $domainSlug, $courseTitle]) {
            if (!isset($domains[$domainSlug])) {
                $domains[$domainSlug] = (new LearningDomain())->setName($domainName)->setSlug($domainSlug);
                $entityManager->persist($domains[$domainSlug]);
            }

            $subject = (new Subject())
                ->setName($subjectName)
                ->setSlug($slug)
                ->setIsActive(true);
            $subject->setLearningDomain($domains[$domainSlug]);
            $course = (new Course())
                ->setTitle($courseTitle)
                ->setSlug($slug.'-course')
                ->setPosition(1);
            $course->setSubject($subject);

            $entityManager->persist($subject);
            $entityManager->persist($course);
        }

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

    public function testEachSpaceShowsOnlyItsSubjectCoursesAndMarksItsSidebarLinkActive(): void
    {
        $this->loginAsAdministrator();

        foreach ([
            'anglais' => 'Cours anglais',
            'japonais' => 'Cours japonais',
            'echecs' => 'Cours échecs',
            'solfege' => 'Cours solfège',
        ] as $slug => $expectedCourse) {
            $crawler = $this->client->request('GET', '/mes-cours/'.$slug);

            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', match ($slug) {
                'anglais' => 'Anglais',
                'japonais' => 'Japonais',
                'echecs' => 'Échecs',
                'solfege' => 'Solfège',
            });
            self::assertCount(1, $crawler->filter('.course-link'));
            self::assertStringContainsString($expectedCourse, trim($crawler->filter('.course-link')->text()));
            self::assertSame(
                '/mes-cours/'.$slug,
                $crawler->filter('.sidebar-subcategories a[aria-current="page"]')->attr('href')
            );

            foreach ([
                'Cours anglais',
                'Cours japonais',
                'Cours échecs',
                'Cours solfège',
            ] as $courseTitle) {
                if ($courseTitle !== $expectedCourse) {
                    self::assertStringNotContainsString($courseTitle, $crawler->filter('.courses-list')->text());
                }
            }
        }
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
