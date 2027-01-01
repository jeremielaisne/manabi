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
        $subjects = [];
        foreach ([
            'anglais' => ['Anglais', 'Langues', 'langues'],
            'japonais' => ['Japonais', 'Langues', 'langues'],
            'echecs' => ['Échecs', 'Jeux', 'jeux'],
            'solfege' => ['Solfège', 'Musique', 'musique'],
            'theorie-musicale' => ['Théorie musicale', 'Musique', 'musique'],
        ] as $slug => [$subjectName, $domainName, $domainSlug]) {
            if (!isset($domains[$domainSlug])) {
                $domains[$domainSlug] = (new LearningDomain())->setName($domainName)->setSlug($domainSlug);
                $entityManager->persist($domains[$domainSlug]);
            }

            $subject = (new Subject())
                ->setName($subjectName)
                ->setSlug($slug)
                ->setIsActive(true);
            $subject->setLearningDomain($domains[$domainSlug]);
            $subjects[$slug] = $subject;
            $entityManager->persist($subject);
        }

        $courses = [
            'anglais' => [
                ['Grammaire', 'anglais-grammaire', 1, [
                    ['Le présent simple', 'present-simple', 1],
                    ['Le présent continu', 'present-continu', 2],
                ]],
                ['Conjugaison', 'anglais-conjugaison', 2, [
                    ['Le prétérit', 'preterit', 1],
                ]],
            ],
            'japonais' => [
                ['Bases du japonais', 'japonais-bases', 1, [
                    ['Les hiragana', 'hiragana', 1],
                ]],
            ],
            'echecs' => [
                ['Ouvertures', 'echecs-ouvertures', 1, [
                    ['Développer ses pièces', 'developpement', 1],
                ]],
            ],
            'solfege' => [
                ['Lecture musicale', 'solfege-lecture', 1, [
                    ['Lire les notes', 'lecture-notes', 1],
                ]],
            ],
            'theorie-musicale' => [
                ['Théorie musicale', 'theorie-musicale-cours', 1, [
                    ['Les bases musicales', 'bases-musicales', 1],
                ]],
            ],
        ];

        foreach ($courses as $subjectSlug => $subjectCourses) {
            foreach ($subjectCourses as [$courseTitle, $courseSlug, $coursePosition, $courseLessons]) {
                $course = (new Course())
                    ->setTitle($courseTitle)
                    ->setSlug($courseSlug)
                    ->setPosition($coursePosition);
                $course->setSubject($subjects[$subjectSlug]);
                $entityManager->persist($course);

                foreach ($courseLessons as [$lessonTitle, $lessonSlug, $lessonPosition]) {
                    $lesson = (new Lesson())
                        ->setTitle($lessonTitle)
                        ->setSlug($lessonSlug)
                        ->setPosition($lessonPosition);
                    $lesson->setCourse($course);
                    $entityManager->persist($lesson);

                    if ('present-simple' === $lessonSlug) {
                        $exercise = (new Exercise())
                            ->setTitle('Choisir la bonne forme')
                            ->setType('multiple_choice')
                            ->setInstruction('Choisis la forme correcte.')
                            ->setQuestion('She ___ English.')
                            ->setChoices(['speak', 'speaks'])
                            ->setCorrectAnswer(['speaks'])
                            ->setPosition(1);
                        $exercise->setLesson($lesson);
                        $entityManager->persist($exercise);
                    }
                }
            }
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

    public function testEachSpaceShowsOnlyItsSubjectLessonsAndGroupsThemByCourse(): void
    {
        $this->loginAsAdministrator();

        $expected = [
            'english' => ['Anglais', ['Le présent simple', 'Le présent continu', 'Le prétérit'], ['Grammaire', 'Conjugaison']],
            'japanese' => ['Japonais', ['Les hiragana'], ['Bases du japonais']],
            'chess' => ['Échecs', ['Développer ses pièces'], ['Ouvertures']],
            'music-theory' => ['Solfège', ['Lire les notes'], ['Lecture musicale']],
        ];

        foreach ($expected as $slug => [$subjectName, $lessonTitles, $categoryTitles]) {
            $crawler = $this->client->request('GET', '/courses/'.$slug);

            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', $subjectName);
            self::assertCount(count($lessonTitles), $crawler->filter('.lesson-category-list a'));
            self::assertCount(count($categoryTitles), $crawler->filter('.lesson-category'));
            self::assertCount(0, $crawler->filter('.lesson-category h2 a'));
            self::assertSame(
                '/courses/'.$slug,
                $crawler->filter('.sidebar-subcategories a[aria-current="page"]')->attr('href')
            );

            $lessonUrl = $crawler->filter('.lesson-category-list a')->first()->attr('href');
            self::assertIsString($lessonUrl);
            self::assertStringStartsWith('/'.$slug.'/lesson/', $lessonUrl);
            $this->client->request('GET', $lessonUrl);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', $lessonTitles[0]);

            $pageText = $crawler->filter('.learning-space-lessons')->text();
            foreach ($lessonTitles as $lessonTitle) {
                self::assertStringContainsString($lessonTitle, $pageText);
            }

            foreach ($categoryTitles as $index => $categoryTitle) {
                self::assertSame($categoryTitle, trim($crawler->filter('.lesson-category h2')->eq($index)->text()));
            }

            foreach ($expected as $otherSlug => [, $otherLessonTitles]) {
                if ($otherSlug !== $slug) {
                    foreach ($otherLessonTitles as $otherLessonTitle) {
                        self::assertStringNotContainsString($otherLessonTitle, $pageText);
                    }
                }
            }
        }
    }

    public function testLessonAndExerciseNavigationAndAnswerCheckingStillWork(): void
    {
        $this->loginAsAdministrator();
        $crawler = $this->client->request('GET', '/courses/english');

        $crawler = $this->client->click($crawler->filter('.lesson-category-list a')->first()->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Le présent simple');

        $crawler = $this->client->click($crawler->filter('.exercise-link')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Choisir la bonne forme');

        $interaction = $crawler->filter('.exercise-interaction');
        $checkUrl = $interaction->attr('data-exercise-check-url-value');
        $csrfToken = $interaction->attr('data-exercise-csrf-token-value');
        self::assertNotNull($checkUrl);
        self::assertStringStartsWith('/english/exercise/', $checkUrl);
        self::assertNotNull($csrfToken);
        self::assertCount(0, $crawler->filter('a[href^="/exercises/new"]'));

        $this->client->jsonRequest('POST', $checkUrl, [
            'answer' => 'speaks',
            '_token' => $csrfToken,
        ]);

        self::assertResponseIsSuccessful();
        $result = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($result['correct']);
    }

    public function testSubjectScopedLessonAndExerciseRoutesRejectMismatchedSlugs(): void
    {
        $this->loginAsAdministrator();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $lesson = $entityManager->getRepository(Lesson::class)->findOneBy(['slug' => 'present-simple']);
        $exercise = $entityManager->getRepository(Exercise::class)->findOneBy(['title' => 'Choisir la bonne forme']);
        self::assertInstanceOf(Lesson::class, $lesson);
        self::assertInstanceOf(Exercise::class, $exercise);
        self::assertNotNull($lesson->getId());
        self::assertNotNull($exercise->getId());

        $this->client->request('GET', '/japanese/lesson/'.$lesson->getId());
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/japanese/exercise/'.$exercise->getId());
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/japanese/lesson/'.$lesson->getId().'/edit');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/japanese/exercise/'.$exercise->getId().'/edit');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/japanese/lesson/'.$lesson->getId());
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/japanese/exercise/'.$exercise->getId());
        self::assertResponseStatusCodeSame(404);

        $this->client->jsonRequest('POST', '/japanese/exercise/'.$exercise->getId().'/check', [
            'answer' => 'speaks',
            '_token' => 'unused',
        ]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testOldFrenchSubjectSlugsAreNotAcceptedInUrls(): void
    {
        $this->loginAsAdministrator();

        foreach (['anglais', 'japonais', 'echecs', 'solfege'] as $oldSlug) {
            $this->client->request('GET', '/courses/'.$oldSlug);
            self::assertResponseStatusCodeSame(404);
        }

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $lesson = $entityManager->getRepository(Lesson::class)->findOneBy(['slug' => 'present-simple']);
        $exercise = $entityManager->getRepository(Exercise::class)->findOneBy(['title' => 'Choisir la bonne forme']);
        self::assertInstanceOf(Lesson::class, $lesson);
        self::assertInstanceOf(Exercise::class, $exercise);
        $this->client->request('GET', '/anglais/lesson/'.$lesson->getId());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/anglais/exercise/'.$exercise->getId());
        self::assertResponseStatusCodeSame(404);
    }

    public function testExerciseRoutesUseTheMappedEnglishSlugForEverySubject(): void
    {
        $this->loginAsAdministrator();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        foreach ([
            'english' => 'anglais',
            'japanese' => 'japonais',
            'chess' => 'echecs',
            'music-theory' => 'solfege',
        ] as $urlSlug => $databaseSlug) {
            $subject = $entityManager->getRepository(Subject::class)->findOneBy(['slug' => $databaseSlug]);
            self::assertInstanceOf(Subject::class, $subject);
            $course = $entityManager->getRepository(Course::class)->findOneBy(['subject' => $subject]);
            self::assertInstanceOf(Course::class, $course);
            $lesson = $entityManager->getRepository(Lesson::class)->findOneBy(['course' => $course]);
            self::assertInstanceOf(Lesson::class, $lesson);

            $exercise = (new Exercise())
                ->setTitle('Route test')
                ->setType('multiple_choice')
                ->setPosition(10)
                ->setChoices(['A', 'B'])
                ->setCorrectAnswer(['A']);
            $exercise->setLesson($lesson);
            $entityManager->persist($exercise);
            $entityManager->flush();
            self::assertNotNull($exercise->getId());

            $this->client->request('GET', '/'.$urlSlug.'/exercise/'.$exercise->getId());
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', 'Route test');
        }
    }

    public function testDistinctMusicTheorySubjectHasItsOwnEnglishUrl(): void
    {
        $this->loginAsAdministrator();

        $crawler = $this->client->request('GET', '/courses/musical-theory');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Théorie musicale');
        self::assertStringContainsString('/musical-theory/lesson/', $crawler->filter('.lesson-category-list a')->attr('href'));
    }

    public function testOldSubjectAndCourseDetailRoutesAreNoLongerAvailableForGet(): void
    {
        $this->loginAsAdministrator();

        $this->client->request('GET', '/subject/1');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/course/1');
        self::assertResponseStatusCodeSame(404);
    }

    public function testOldGenericLessonAndExerciseShowRoutesAreNoLongerAvailable(): void
    {
        $this->loginAsAdministrator();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $lesson = $entityManager->getRepository(Lesson::class)->findOneBy(['slug' => 'present-simple']);
        $exercise = $entityManager->getRepository(Exercise::class)->findOneBy(['title' => 'Choisir la bonne forme']);
        self::assertInstanceOf(Lesson::class, $lesson);
        self::assertInstanceOf(Exercise::class, $exercise);

        $this->client->request('GET', '/lesson/'.$lesson->getId());
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/exercise/'.$exercise->getId());
        self::assertResponseStatusCodeSame(404);
    }

    public function testChessSpaceRemainsAccessibleBeforeItsSubjectDataIsConfigured(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $subject = $entityManager->getRepository(Subject::class)->findOneBy(['slug' => 'echecs']);
        self::assertInstanceOf(Subject::class, $subject);

        foreach ($subject->getCourses() as $course) {
            foreach ($course->getLessons() as $lesson) {
                $entityManager->remove($lesson);
            }
            $entityManager->remove($course);
        }
        $entityManager->remove($subject);
        $entityManager->flush();

        $this->loginAsAdministrator();
        $crawler = $this->client->request('GET', '/courses/chess');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Échecs');
        self::assertStringContainsString('Cette matière n’est pas encore configurée', $crawler->filter('.lesson-page')->text());
        self::assertCount(0, $crawler->filter('.lesson-category-list a'));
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
