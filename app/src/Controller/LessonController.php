<?php

namespace App\Controller;

use App\Entity\Course;
use App\Entity\Lesson;
use App\Enum\SubjectUrlSlug;
use App\Form\LessonType;
use App\Repository\ExerciseRepository;
use App\Repository\LessonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class LessonController extends AbstractController
{
    #[Route('/lessons', name: 'app_lesson_index', methods: ['GET'])]
    public function index(LessonRepository $lessonRepository): Response
    {
        $lessons = $lessonRepository->findAllOrdered();
        $subjectRouteSlugs = [];
        foreach ($lessons as $lesson) {
            $id = $lesson->getId();
            $subjectUrlSlug = SubjectUrlSlug::fromDatabaseSlug($lesson->getCourse()?->getSubject()?->getSlug());
            if (null !== $id && null !== $subjectUrlSlug) {
                $subjectRouteSlugs[$id] = $subjectUrlSlug->value;
            }
        }

        return $this->render('lesson/index.html.twig', [
            'lessons' => $lessons,
            'subject_route_slugs' => $subjectRouteSlugs,
        ]);
    }

    #[Route('/{subjectSlug}/lesson/{id}', name: 'app_lesson_show', methods: ['GET'])]
    public function show(
        string $subjectSlug,
        Lesson $lesson,
        LessonRepository $lessonRepository,
        ExerciseRepository $exerciseRepository,
        TranslatorInterface $translator,
    ): Response {
        $course = $this->assertLessonBelongsToSubject($lesson, $subjectSlug);
        $subjectUrlSlug = SubjectUrlSlug::fromDatabaseSlug($course->getSubject()?->getSlug())
            ?? throw $this->createNotFoundException();

        $lessons = $lessonRepository->findOrderedForCourse($course);
        $exercises = $exerciseRepository->findOrderedForLesson($lesson);

        $currentIndex = array_search($lesson, $lessons, true);

        return $this->render('lesson/show.html.twig', [
            'lesson' => $lesson,
            'course' => $course,
            'subject_route_slug' => $subjectUrlSlug->value,
            'subject_name' => $translator->trans($subjectUrlSlug->translationKey(), domain: 'messages'),
            'subject_domain_name' => $translator->trans($subjectUrlSlug->learningDomainTranslationKey(), domain: 'messages'),
            'exercises' => $exercises,
            'previousLesson' => $lessons[$currentIndex - 1] ?? null,
            'nextLesson' => $lessons[$currentIndex + 1] ?? null,
        ]);
    }

    #[Route('/{subjectSlug}/lesson/{id}/edit', name: 'app_lesson_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, string $subjectSlug, Lesson $lesson, EntityManagerInterface $entityManager): Response
    {
        $this->assertLessonBelongsToSubject($lesson, $subjectSlug);

        $form = $this->createForm(LessonType::class, $lesson);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_lesson_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('lesson/edit.html.twig', [
            'lesson' => $lesson,
            'form' => $form,
            'subject_route_slug' => $subjectSlug,
        ]);
    }

    #[Route('/{subjectSlug}/lesson/{id}', name: 'app_lesson_delete', methods: ['POST'])]
    public function delete(Request $request, string $subjectSlug, Lesson $lesson, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $this->assertLessonBelongsToSubject($lesson, $subjectSlug);
        $lessonUrl = ['subjectSlug' => $subjectSlug, 'id' => $lesson->getId()];

        if (!$this->isCsrfTokenValid('delete'.$lesson->getId(), $request->getPayload()->getString('_token'))) {
            return $this->redirectToRoute('app_lesson_show', $lessonUrl, Response::HTTP_SEE_OTHER);
        }

        if (!$lesson->getExercises()->isEmpty()) {
            $this->addFlash('warning', $translator->trans('flash.lesson_has_exercises', domain: 'messages'));

            return $this->redirectToRoute('app_lesson_show', $lessonUrl, Response::HTTP_SEE_OTHER);
        }

        $entityManager->remove($lesson);
        $entityManager->flush();
        $this->addFlash('success', $translator->trans('flash.lesson_deleted', domain: 'messages'));

        return $this->redirectToRoute('app_learning_space_lessons', ['slug' => $subjectSlug], Response::HTTP_SEE_OTHER);
    }

    private function assertLessonBelongsToSubject(Lesson $lesson, string $subjectSlug): Course
    {
        $course = $lesson->getCourse();
        $subject = $course?->getSubject();

        $subjectUrlSlug = SubjectUrlSlug::tryFrom($subjectSlug);
        if (null === $course || null === $subject || null === $subjectUrlSlug || $subject->getSlug() !== $subjectUrlSlug->databaseSlug()) {
            throw $this->createNotFoundException();
        }

        return $course;
    }
}
