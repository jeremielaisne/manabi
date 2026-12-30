<?php

namespace App\Tests\Controller;

use App\Controller\CourseController;
use App\Controller\ExerciseController;
use App\Controller\LessonController;
use App\Controller\SubjectController;
use App\Entity\Course;
use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\Subject;
use App\Repository\LessonRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class ControllerDataConsistencyTest extends TestCase
{
    public function testExerciseCreationRequiresALessonId(): void
    {
        $controller = new ExerciseController();
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $lessonRepository = $this->createMock(LessonRepository::class);
        $lessonRepository->expects(self::never())->method('find');

        $this->expectException(BadRequestHttpException::class);

        $controller->new(Request::create('/exercise/new', 'POST'), $entityManager, $lessonRepository);
    }

    public function testCorrectExerciseAnswerReturnsItsExplanation(): void
    {
        $controller = new ExerciseController();
        $request = $this->createExerciseCheckRequest('red', 'valid-token');
        [$request] = $this->configureController($controller, $request);
        $exercise = (new Exercise())
            ->setChoices(['red', 'blue'])
            ->setCorrectAnswer(['red'])
            ->setExplanation('Red is the correct choice.');

        $response = $controller->check($request, $exercise);
        $result = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertTrue($result['correct']);
        self::assertSame('Red is the correct choice.', $result['explanation']);
    }

    public function testIncorrectExerciseAnswerDoesNotReturnTheExplanation(): void
    {
        $controller = new ExerciseController();
        $request = $this->createExerciseCheckRequest('blue', 'valid-token');
        [$request] = $this->configureController($controller, $request);
        $exercise = (new Exercise())
            ->setChoices(['red', 'blue'])
            ->setCorrectAnswer(['red'])
            ->setExplanation('Red is the correct choice.');

        $response = $controller->check($request, $exercise);
        $result = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertFalse($result['correct']);
        self::assertArrayNotHasKey('explanation', $result);
    }

    public function testExerciseAnswerCheckRejectsAnInvalidCsrfToken(): void
    {
        $controller = new ExerciseController();
        $request = $this->createExerciseCheckRequest('red', 'invalid-token');
        [$request] = $this->configureController($controller, $request, false);

        $response = $controller->check($request, new Exercise());

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testCourseWithLessonsCannotBeDeleted(): void
    {
        $controller = new CourseController();
        [$request, $session] = $this->configureController($controller);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('remove');
        $entityManager->expects(self::never())->method('flush');

        $course = new Course();
        $course->addLesson(new Lesson());

        $response = $controller->delete($request, $course, $entityManager);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertNotEmpty($session->getFlashBag()->get('warning'));
    }

    public function testLessonWithExercisesCannotBeDeleted(): void
    {
        $controller = new LessonController();
        [$request, $session] = $this->configureController($controller);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('remove');
        $entityManager->expects(self::never())->method('flush');

        $lesson = new Lesson();
        $lesson->addExercise(new Exercise());

        $response = $controller->delete($request, $lesson, $entityManager);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertNotEmpty($session->getFlashBag()->get('warning'));
    }

    public function testSubjectWithCoursesCannotBeDeleted(): void
    {
        $controller = new SubjectController();
        [$request, $session] = $this->configureController($controller);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('remove');
        $entityManager->expects(self::never())->method('flush');

        $subject = new Subject();
        $subject->addCourse(new Course());

        $response = $controller->delete($request, $subject, $entityManager);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertNotEmpty($session->getFlashBag()->get('warning'));
    }

    /**
     * @return array{Request, Session}
     */
    private function configureController(AbstractController $controller, ?Request $request = null, bool $csrfTokenIsValid = true): array
    {
        $request ??= Request::create('/', 'POST', ['_token' => 'valid-token']);
        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $csrfTokenManager = $this->createStub(CsrfTokenManagerInterface::class);
        $csrfTokenManager->method('isTokenValid')->willReturn($csrfTokenIsValid);

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/redirect');

        $container = new Container();
        $container->set('request_stack', $requestStack);
        $container->set('security.csrf.token_manager', $csrfTokenManager);
        $container->set('router', $urlGenerator);
        $controller->setContainer($container);

        return [$request, $session];
    }

    private function createExerciseCheckRequest(string $answer, string $csrfToken): Request
    {
        return Request::create(
            '/exercise/1/check',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode([
                'answer' => $answer,
                '_token' => $csrfToken,
            ], JSON_THROW_ON_ERROR)
        );
    }
}
