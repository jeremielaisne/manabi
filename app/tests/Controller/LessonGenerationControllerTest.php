<?php

namespace App\Tests\Controller;

use App\AI\GeminiContentGenerator;
use App\AI\GeminiUsageTracker;
use App\AI\LessonGeneration\LessonGenerationParameters;
use App\Entity\Course;
use App\Entity\Exercise;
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
        self::assertSelectorExists('form[aria-busy="false"][data-action*="submit->course-selection#startSubmission"]');
        self::assertSelectorExists('[data-course-selection-target="courseField"]:not([hidden])');
        self::assertSelectorExists('button[type="submit"][data-course-selection-target="submitButton"]:not([disabled])');
        self::assertSelectorExists('[data-course-selection-target="spinner"].spinner-border[hidden]');
        self::assertSelectorExists('[role="status"][aria-live="polite"]');
        self::assertSelectorExists('select[name="lesson_generation_parameters[subject]"]');
        self::assertSelectorExists('select[name="lesson_generation_parameters[course]"]');
        self::assertSelectorExists(sprintf(
            'select[name="lesson_generation_parameters[course]"] option[value="%s"][data-create-new-course="true"]',
            LessonGenerationParameters::CREATE_NEW_COURSE
        ));
        self::assertSelectorNotExists('input[name="lesson_generation_parameters[createNewCourse]"]');
        self::assertSelectorExists('input[name="lesson_generation_parameters[newCourseTitle]"]');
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
            'lesson_generation_parameters[course]' => LessonGenerationParameters::CREATE_NEW_COURSE,
            'lesson_generation_parameters[newCourseTitle]' => 'Cours de test',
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
        $preview = $this->generatePreview($course->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Modifier la leçon générée');
        self::assertSelectorTextContains('[role="status"]', 'La leçon n’est pas encore enregistrée.');
        self::assertSame('Le présent simple', $preview->filter('input[name="generated_lesson_edit[title]"]')->attr('value'));
        self::assertSame(
            (string) $course->getId(),
            $preview->filter('select[name="generated_lesson_edit[course]"] option[selected]')->attr('value')
        );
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
        self::assertSame(0, $entityManager->getRepository(Exercise::class)->count([]));
    }

    public function testCreatesNewCourseOnlyAfterPreviewConfirmationAndKeepsItDuringPreviewUpdate(): void
    {
        $this->loginAsAdministrator();
        $this->installGeneratedResponse();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');
        $form = $crawler->selectButton('Générer la leçon')->form([
            'lesson_generation_parameters[subject]' => (string) $this->subject->getId(),
            'lesson_generation_parameters[theme]' => 'Le prétérit',
            'lesson_generation_parameters[level]' => 'intermediate',
            'lesson_generation_parameters[course]' => LessonGenerationParameters::CREATE_NEW_COURSE,
            'lesson_generation_parameters[newCourseTitle]' => 'Grammaire anglaise',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/lesson-generation/preview');

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(0, $entityManager->getRepository(Course::class)->count([]));
        $preview = $this->client->followRedirect();
        self::assertSame(
            LessonGenerationParameters::CREATE_NEW_COURSE,
            $preview->filter('select[name="generated_lesson_edit[course]"] option[selected]')->attr('value')
        );
        self::assertSame('Grammaire anglaise', $preview->filter('input[name="generated_lesson_edit[new_course_title]"]')->attr('value'));
        $this->client->submit($preview->selectButton('Mettre à jour la prévisualisation')->form());
        self::assertResponseRedirects('/admin/lesson-generation/preview');
        $preview = $this->client->followRedirect();
        self::assertSame('Grammaire anglaise', $preview->filter('input[name="generated_lesson_edit[new_course_title]"]')->attr('value'));
        self::assertSame(0, $entityManager->getRepository(Course::class)->count([]));
        $this->client->submit($preview->selectButton('Valider et enregistrer la leçon')->form());

        self::assertResponseRedirects('/english/lesson/1');
        $course = $entityManager->getRepository(Course::class)->findOneBy(['subject' => $this->subject]);
        self::assertInstanceOf(Course::class, $course);
        self::assertSame('Grammaire anglaise', $course->getTitle());
        self::assertSame('grammaire-anglaise', $course->getSlug());
        self::assertSame(1, $course->getPosition());
        self::assertSame($course->getId(), $entityManager->getRepository(Lesson::class)->findOneBy([])?->getCourse()?->getId());
    }

    public function testExistingCourseCanBeChangedDuringPreviewAndChoiceIsRetained(): void
    {
        $this->createCourse('Grammaire', 'anglais-grammaire', 1);
        $selectedCourse = $this->createCourse('Conjugaison', 'anglais-conjugaison', 2);
        $preview = $this->generatePreview($selectedCourse->getId());
        self::assertCount(4, $preview->filter('select[name="generated_lesson_edit[course]"] option'));
        self::assertSame(
            (string) $selectedCourse->getId(),
            $preview->filter('select[name="generated_lesson_edit[course]"] option[selected]')->attr('value')
        );

        $form = $preview->selectButton('Mettre à jour la prévisualisation')->form();
        $form['generated_lesson_edit[course]'] = (string) $this->findCourseId('Grammaire');
        $this->client->submit($form);
        self::assertResponseRedirects('/admin/lesson-generation/preview');
        $preview = $this->client->followRedirect();
        self::assertSame(
            (string) $this->findCourseId('Grammaire'),
            $preview->filter('select[name="generated_lesson_edit[course]"] option[selected]')->attr('value')
        );

        $this->client->submit($preview->selectButton('Valider et enregistrer la leçon')->form());

        self::assertResponseRedirects('/english/lesson/1');
        $lesson = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Lesson::class)->findOneBy(['title' => 'Le présent simple']);
        self::assertInstanceOf(Lesson::class, $lesson);
        self::assertSame('Grammaire', $lesson->getCourse()?->getTitle());
    }

    public function testGenerationFailureDoesNotCreateNewCourse(): void
    {
        $this->loginAsAdministrator();
        $this->installProviderFailure();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');
        $form = $crawler->selectButton('Générer la leçon')->form([
            'lesson_generation_parameters[subject]' => (string) $this->subject->getId(),
            'lesson_generation_parameters[theme]' => 'Le prétérit',
            'lesson_generation_parameters[level]' => 'beginner',
            'lesson_generation_parameters[course]' => LessonGenerationParameters::CREATE_NEW_COURSE,
            'lesson_generation_parameters[newCourseTitle]' => 'Cours abandonné',
        ]);
        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));
    }

    public function testAbandoningPreviewDoesNotCreateNewCourse(): void
    {
        $this->loginAsAdministrator();
        $this->installGeneratedResponse();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');
        $form = $crawler->selectButton('Générer la leçon')->form([
            'lesson_generation_parameters[subject]' => (string) $this->subject->getId(),
            'lesson_generation_parameters[theme]' => 'Le prétérit',
            'lesson_generation_parameters[level]' => 'beginner',
            'lesson_generation_parameters[course]' => LessonGenerationParameters::CREATE_NEW_COURSE,
            'lesson_generation_parameters[newCourseTitle]' => 'Cours abandonné',
        ]);
        $this->client->submit($form);
        $preview = $this->client->followRedirect();
        $this->client->click($preview->filter('a.back-link')->link());
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));
    }

    public function testCourseChoicesAreScopedToTheSelectedSubjectOnSubmission(): void
    {
        $ownCourse = $this->createCourse('Grammaire', 'anglais-grammaire');
        $otherDomain = (new LearningDomain())->setName('Musique')->setSlug('musique');
        $otherSubject = (new Subject())->setName('Solfège')->setSlug('solfege')->setIsActive(true);
        $otherSubject->setLearningDomain($otherDomain);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($otherDomain);
        $entityManager->persist($otherSubject);
        $foreignCourse = (new Course())->setTitle('Cours étranger')->setSlug('cours-etranger')->setPosition(1);
        $foreignCourse->setSubject($otherSubject);
        $entityManager->persist($foreignCourse);
        $entityManager->flush();

        $this->loginAsAdministrator();
        $this->installGeneratedResponse();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');
        self::assertSame(
            (string) $this->subject->getId(),
            $crawler->filter(sprintf('select[name="lesson_generation_parameters[course]"] option[value="%d"]', $ownCourse->getId()))->attr('data-subject-id')
        );
        self::assertSame(
            (string) $otherSubject->getId(),
            $crawler->filter(sprintf('select[name="lesson_generation_parameters[course]"] option[value="%d"]', $foreignCourse->getId()))->attr('data-subject-id')
        );
        $form = $crawler->selectButton('Générer la leçon')->form([
            'lesson_generation_parameters[subject]' => (string) $this->subject->getId(),
            'lesson_generation_parameters[course]' => (string) $foreignCourse->getId(),
            'lesson_generation_parameters[theme]' => 'Le prétérit',
            'lesson_generation_parameters[level]' => 'beginner',
        ]);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->providerRequestCount);
    }

    public function testMissingCourseSelectionPreventsGeminiCall(): void
    {
        $this->loginAsAdministrator();
        $this->installGeneratedResponse();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');
        $form = $crawler->selectButton('Générer la leçon')->form([
            'lesson_generation_parameters[subject]' => (string) $this->subject->getId(),
            'lesson_generation_parameters[theme]' => 'Le prétérit',
            'lesson_generation_parameters[level]' => 'beginner',
        ]);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains(
            'form[name="lesson_generation_parameters"]',
            'Sélectionne un cours ou choisis d’en créer un nouveau.'
        );
        self::assertSame(0, $this->providerRequestCount);
    }

    public function testSubjectWithoutCoursesHasOnlyTheCreateCourseOption(): void
    {
        $this->loginAsAdministrator();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('select[name="lesson_generation_parameters[course]"] option'));
        self::assertSelectorExists('[data-course-selection-target="noCoursesHelp"]');
    }

    public function testCourseCreationAndDeletionRequireValidCsrf(): void
    {
        $this->loginAsAdministrator();
        $newCoursePage = $this->client->request('GET', '/courses/new?subject='.$this->subject->getId());
        self::assertResponseIsSuccessful();
        $form = $newCoursePage->selectButton('Créer un cours')->form([
            'course_create[subject]' => (string) $this->subject->getId(),
            'course_create[title]' => 'Vocabulaire anglais',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/courses?subject='.$this->subject->getId());
        $course = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->findOneBy(['title' => 'Vocabulaire anglais']);
        self::assertInstanceOf(Course::class, $course);
        self::assertSame('vocabulaire-anglais', $course->getSlug());
        self::assertSame(1, $course->getPosition());

        $duplicatePage = $this->client->request('GET', '/courses/new?subject='.$this->subject->getId());
        $duplicateForm = $duplicatePage->selectButton('Créer un cours')->form([
            'course_create[subject]' => (string) $this->subject->getId(),
            'course_create[title]' => 'Vocabulaire anglais',
        ]);
        $this->client->submit($duplicateForm);
        self::assertSame(1, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));

        $this->client->request('POST', '/courses/'.$course->getId(), ['_token' => 'invalid']);
        self::assertResponseRedirects('/courses');
        self::assertSame(1, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));

        $courseList = $this->client->request('GET', '/courses?subject='.$this->subject->getId());
        $deleteForm = $courseList->filter('form[method="post"][action="/courses/'.$course->getId().'"]')->form();
        self::assertSelectorExists('form[method="post"] [name="_token"]');
        self::assertSelectorExists('form[onsubmit*="confirm"]');
        self::assertSelectorExists('button.course-delete-button.btn-sm.alert-danger svg[aria-hidden="true"]');
        self::assertSelectorTextContains('button.course-delete-button', 'Supprimer');
        $this->client->submit($deleteForm);
        self::assertResponseRedirects('/courses');
        self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->count([]));
    }

    public function testLessonCanBeDeletedOnlyWithValidCsrfAndRedirectsToItsSubject(): void
    {
        $course = $this->createCourse('Cours à supprimer', 'cours-a-supprimer');
        $lessons = [];
        foreach (['Leçon ciblée', 'Leçon à conserver'] as $index => $title) {
            $lesson = (new Lesson())
                ->setTitle($title)
                ->setSlug('lecon-'.$index)
                ->setPosition($index + 1);
            $course->addLesson($lesson);
            $lessons[] = $lesson;
        }
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        foreach ($lessons as $lesson) {
            $entityManager->persist($lesson);
        }
        $entityManager->flush();

        $this->loginAsAdministrator();
        $this->client->request('POST', '/english/lesson/'.$lessons[0]->getId(), ['_token' => 'invalid']);
        self::assertResponseRedirects('/english/lesson/'.$lessons[0]->getId());
        self::assertSame(2, $entityManager->getRepository(Lesson::class)->count([]));

        $lessonPage = $this->client->request('GET', '/english/lesson/'.$lessons[0]->getId());
        $deleteForm = $lessonPage->filter('form[method="post"][action="/english/lesson/'.$lessons[0]->getId().'"]')->form();
        self::assertSelectorExists('form[onsubmit*="confirm"]');
        $this->client->submit($deleteForm);

        self::assertResponseRedirects('/courses/english');
        self::assertSame(1, $entityManager->getRepository(Lesson::class)->count([]));
        self::assertInstanceOf(
            Lesson::class,
            $entityManager->getRepository(Lesson::class)->findOneBy(['title' => 'Leçon à conserver'])
        );
        self::assertNull($entityManager->getRepository(Lesson::class)->find($lessons[0]->getId()));
    }

    public function testDeletingLessonRemovesItsExercisesButPreservesOtherLessonsAndExercises(): void
    {
        $course = $this->createCourse('Cours avec exercices', 'cours-avec-exercices');
        $lessons = [];
        foreach (['Leçon à supprimer', 'Leçon à conserver'] as $index => $title) {
            $lesson = (new Lesson())
                ->setTitle($title)
                ->setSlug('lecon-exercice-'.$index)
                ->setPosition($index + 1);
            $course->addLesson($lesson);
            $lessons[] = $lesson;
        }

        $targetExercises = [];
        foreach (['Exercice ciblé 1', 'Exercice ciblé 2'] as $index => $title) {
            $exercise = (new Exercise())
                ->setTitle($title)
                ->setType('choice')
                ->setPosition($index + 1);
            $lessons[0]->addExercise($exercise);
            $targetExercises[] = $exercise;
        }
        $remainingExercise = (new Exercise())
            ->setTitle('Exercice à conserver')
            ->setType('choice')
            ->setPosition(1);
        $lessons[1]->addExercise($remainingExercise);

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        foreach ($lessons as $lesson) {
            $entityManager->persist($lesson);
        }
        $entityManager->flush();

        $this->loginAsAdministrator();
        $lessonPage = $this->client->request('GET', '/english/lesson/'.$lessons[0]->getId());
        $deleteForm = $lessonPage->filter('form[method="post"][action="/english/lesson/'.$lessons[0]->getId().'"]')->form();
        $this->client->submit($deleteForm);

        self::assertResponseRedirects('/courses/english');
        self::assertSame(1, $entityManager->getRepository(Lesson::class)->count([]));
        self::assertSame(1, $entityManager->getRepository(Exercise::class)->count([]));
        self::assertNull($entityManager->getRepository(Lesson::class)->find($lessons[0]->getId()));
        foreach ($targetExercises as $exercise) {
            self::assertNull($entityManager->getRepository(Exercise::class)->find($exercise->getId()));
        }
        $remainingLesson = $entityManager->getRepository(Lesson::class)->findOneBy(['title' => 'Leçon à conserver']);
        self::assertInstanceOf(Lesson::class, $remainingLesson);
        $storedExercise = $entityManager->getRepository(Exercise::class)->findOneBy(['title' => 'Exercice à conserver']);
        self::assertInstanceOf(Exercise::class, $storedExercise);
        self::assertSame(
            $remainingLesson->getId(),
            $storedExercise->getLesson()?->getId()
        );
    }

    public function testCourseListCanBeFilteredBySubject(): void
    {
        $this->createCourse('Anglais Grammaire', 'anglais-grammaire');
        $otherDomain = (new LearningDomain())->setName('Musique')->setSlug('musique');
        $otherSubject = (new Subject())->setName('Solfège')->setSlug('solfege')->setIsActive(true);
        $otherSubject->setLearningDomain($otherDomain);
        $otherCourse = (new Course())->setTitle('Solfège débutant')->setSlug('solfege-debutant')->setPosition(1);
        $otherCourse->setSubject($otherSubject);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($otherDomain);
        $entityManager->persist($otherSubject);
        $entityManager->persist($otherCourse);
        $entityManager->flush();

        $this->loginAsAdministrator();
        $this->client->request('GET', '/courses?subject='.$this->subject->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Anglais Grammaire');
        self::assertSelectorTextNotContains('table', 'Solfège débutant');
    }

    public function testCourseWithLessonsCannotBeDeleted(): void
    {
        $course = $this->createCourse('Cours avec leçon', 'cours-avec-lecon');
        $lesson = (new Lesson())
            ->setTitle('Leçon')
            ->setSlug('lecon')
            ->setPosition(1);
        $course->addLesson($lesson);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($lesson);
        $entityManager->flush();

        $this->loginAsAdministrator();
        $this->client->request('GET', '/courses/'.$course->getId().'/edit');
        $deleteForm = $this->client->getCrawler()->filter('form[action="/courses/'.$course->getId().'"]')->form();
        $this->client->submit($deleteForm);

        self::assertResponseRedirects('/courses');
        self::assertSame(1, $entityManager->getRepository(Course::class)->count([]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Ce cours contient des leçons. Déplacez-les ou supprimez-les avant de supprimer le cours.');
    }

    public function testLessonAndCourseDeletionRequireAdministratorRole(): void
    {
        $course = $this->createCourse('Cours protégé', 'cours-protege');
        $lesson = (new Lesson())
            ->setTitle('Leçon protégée')
            ->setSlug('lecon-protegee')
            ->setPosition(1);
        $course->addLesson($lesson);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($lesson);
        $entityManager->flush();

        $this->client->request('POST', '/english/lesson/'.$lesson->getId(), ['_token' => 'valid-looking-token']);
        self::assertResponseRedirects('/login');
        self::assertSame(1, $entityManager->getRepository(Lesson::class)->count([]));

        $this->client->request('POST', '/courses/'.$course->getId(), ['_token' => 'valid-looking-token']);
        self::assertResponseRedirects('/login');
        self::assertSame(1, $entityManager->getRepository(Course::class)->count([]));
    }

    public function testOldCourseGenerationUrlRemainsUnavailable(): void
    {
        $this->loginAsAdministrator();

        foreach ([
            '/admin/course-generation',
            '/lessons/new',
            '/exercises/new',
        ] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(404, sprintf('Expected "%s" to be unavailable.', $path));
        }
    }

    private function generatePreview(?int $courseId = null): Crawler
    {
        $this->loginAsAdministrator();
        $this->installGeneratedResponse();
        $crawler = $this->client->request('GET', '/admin/lesson-generation');
        $values = [
            'lesson_generation_parameters[subject]' => (string) $this->subject->getId(),
            'lesson_generation_parameters[theme]' => 'Le présent simple',
            'lesson_generation_parameters[level]' => 'beginner',
        ];
        if (null === $courseId) {
            $values['lesson_generation_parameters[course]'] = LessonGenerationParameters::CREATE_NEW_COURSE;
            $values['lesson_generation_parameters[newCourseTitle]'] = 'Cours de test';
        } else {
            $values['lesson_generation_parameters[course]'] = (string) $courseId;
        }
        $form = $crawler->selectButton('Générer la leçon')->form($values);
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

    private function findCourseId(string $title): int
    {
        $course = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Course::class)->findOneBy(['title' => $title]);
        self::assertInstanceOf(Course::class, $course);

        return $course->getId();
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

    private function installProviderFailure(): void
    {
        $this->providerRequestCount = 0;
        static::getContainer()->set(
            GeminiContentGenerator::class,
            new GeminiContentGenerator(new MockHttpClient(function (): MockResponse {
                ++$this->providerRequestCount;

                return new MockResponse('Unavailable', ['http_code' => 503]);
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
