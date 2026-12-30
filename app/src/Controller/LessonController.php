<?php

namespace App\Controller;

use App\Entity\Lesson;
use App\Form\LessonType;
use App\Repository\CourseRepository;
use App\Repository\ExerciseRepository;
use App\Repository\LessonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/lesson')]
final class LessonController extends AbstractController
{
    #[Route(name: 'app_lesson_index', methods: ['GET'])]
    public function index(LessonRepository $lessonRepository): Response
    {
        return $this->render('lesson/index.html.twig', [
            'lessons' => $lessonRepository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'app_lesson_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, CourseRepository $courseRepository): Response
    {
        $lesson = new Lesson();

        // Retrieve the course from the URL
        $courseId = $request->query->get('course');

        if ($courseId) {
            $course = $courseRepository->find($courseId);

            if (!$course) {
                throw $this->createNotFoundException('Cours introuvable.');
            }

            $lesson->setCourse($course);
        }

        $form = $this->createForm(LessonType::class, $lesson);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($lesson);
            $entityManager->flush();

            return $this->redirectToRoute('app_course_show', [
                'id' => $lesson->getCourse()->getId(),
            ], Response::HTTP_SEE_OTHER);
        }

        return $this->render('lesson/new.html.twig', [
            'lesson' => $lesson,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_lesson_show', methods: ['GET'])]
    public function show(Lesson $lesson, LessonRepository $lessonRepository, ExerciseRepository $exerciseRepository): Response
    {
        $course = $lesson->getCourse();

        if (null === $course) {
            throw new \LogicException('A persisted lesson must belong to a course.');
        }

        $lessons = $lessonRepository->findOrderedForCourse($course);
        $exercises = $exerciseRepository->findOrderedForLesson($lesson);

        $currentIndex = array_search($lesson, $lessons, true);

        return $this->render('lesson/show.html.twig', [
            'lesson' => $lesson,
            'course' => $course,
            'exercises' => $exercises,
            'previousLesson' => $lessons[$currentIndex - 1] ?? null,
            'nextLesson' => $lessons[$currentIndex + 1] ?? null,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_lesson_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Lesson $lesson, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(LessonType::class, $lesson);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_lesson_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('lesson/edit.html.twig', [
            'lesson' => $lesson,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_lesson_delete', methods: ['POST'])]
    public function delete(Request $request, Lesson $lesson, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$lesson->getId(), $request->getPayload()->getString('_token'))) {
            if (!$lesson->getExercises()->isEmpty()) {
                $this->addFlash('warning', 'Cette leçon contient des exercices. Déplacez-les ou supprimez-les avant de supprimer la leçon.');

                return $this->redirectToRoute('app_lesson_index', [], Response::HTTP_SEE_OTHER);
            }

            $entityManager->remove($lesson);
            $entityManager->flush();
            $this->addFlash('success', 'La leçon a été supprimée.');
        }

        return $this->redirectToRoute('app_lesson_index', [], Response::HTTP_SEE_OTHER);
    }
}
