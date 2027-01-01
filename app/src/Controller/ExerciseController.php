<?php

namespace App\Controller;

use App\Entity\Exercise;
use App\Enum\SubjectUrlSlug;
use App\Form\ExerciseType;
use App\Repository\ExerciseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ExerciseController extends AbstractController
{
    #[Route('/exercises', name: 'app_exercise_index', methods: ['GET'])]
    public function index(ExerciseRepository $exerciseRepository): Response
    {
        $exercises = $exerciseRepository->findAllOrdered();
        $subjectRouteSlugs = [];
        foreach ($exercises as $exercise) {
            $id = $exercise->getId();
            $subjectUrlSlug = SubjectUrlSlug::fromDatabaseSlug($exercise->getLesson()?->getCourse()?->getSubject()?->getSlug());
            if (null !== $id && null !== $subjectUrlSlug) {
                $subjectRouteSlugs[$id] = $subjectUrlSlug->value;
            }
        }

        return $this->render('exercise/index.html.twig', [
            'exercises' => $exercises,
            'subject_route_slugs' => $subjectRouteSlugs,
        ]);
    }

    #[Route('/{subjectSlug}/exercise/{id}', name: 'app_exercise_show', methods: ['GET'])]
    public function show(string $subjectSlug, Exercise $exercise, TranslatorInterface $translator): Response
    {
        $this->assertExerciseBelongsToSubject($exercise, $subjectSlug);
        $subjectUrlSlug = SubjectUrlSlug::tryFrom($subjectSlug) ?? throw $this->createNotFoundException();

        return $this->render('exercise/show.html.twig', [
            'exercise' => $exercise,
            'subject_route_slug' => $subjectUrlSlug->value,
            'subject_name' => $translator->trans($subjectUrlSlug->translationKey(), domain: 'messages'),
        ]);
    }

    #[Route('/{subjectSlug}/exercise/{id}/check', name: 'app_exercise_check', methods: ['POST'])]
    public function check(Request $request, string $subjectSlug, Exercise $exercise, TranslatorInterface $translator): JsonResponse
    {
        $this->assertExerciseBelongsToSubject($exercise, $subjectSlug);

        $payload = $request->getPayload();

        if (!$this->isCsrfTokenValid('exercise-check'.$exercise->getId(), $payload->getString('_token'))) {
            return $this->json([
                'message' => $translator->trans('exercise.feedback.csrf_error', domain: 'messages'),
            ], Response::HTTP_FORBIDDEN);
        }

        $answer = trim($payload->getString('answer'));

        if ('' === $answer) {
            return $this->json([
                'message' => $translator->trans('exercise.feedback.select_answer', domain: 'messages'),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $answerIsAnAvailableChoice = in_array($answer, $exercise->getChoices(), true);
        $isCorrect = $answerIsAnAvailableChoice && in_array($answer, $exercise->getCorrectAnswer(), true);

        $result = [
            'correct' => $isCorrect,
            'message' => $isCorrect
                ? $translator->trans('exercise.feedback.correct', domain: 'messages')
                : $translator->trans('exercise.feedback.incorrect', domain: 'messages'),
        ];

        if ($isCorrect && null !== $exercise->getExplanation() && '' !== trim($exercise->getExplanation())) {
            $result['explanation'] = $exercise->getExplanation();
        }

        return $this->json($result);
    }

    #[Route('/{subjectSlug}/exercise/{id}/edit', name: 'app_exercise_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, string $subjectSlug, Exercise $exercise, EntityManagerInterface $entityManager): Response
    {
        $this->assertExerciseBelongsToSubject($exercise, $subjectSlug);

        $form = $this->createForm(ExerciseType::class, $exercise);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_exercise_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('exercise/edit.html.twig', [
            'exercise' => $exercise,
            'form' => $form,
            'subject_route_slug' => $subjectSlug,
        ]);
    }

    #[Route('/{subjectSlug}/exercise/{id}', name: 'app_exercise_delete', methods: ['POST'])]
    public function delete(Request $request, string $subjectSlug, Exercise $exercise, EntityManagerInterface $entityManager): Response
    {
        $this->assertExerciseBelongsToSubject($exercise, $subjectSlug);

        if ($this->isCsrfTokenValid('delete'.$exercise->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($exercise);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_exercise_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/exercise-generation', name: 'app_exercise_generation', methods: ['GET'])]
    public function generation(): Response
    {
        return $this->render('exercise/generation.html.twig');
    }

    private function assertExerciseBelongsToSubject(Exercise $exercise, string $subjectSlug): void
    {
        $lesson = $exercise->getLesson();
        $course = $lesson?->getCourse();
        $subject = $course?->getSubject();

        $subjectUrlSlug = SubjectUrlSlug::tryFrom($subjectSlug);
        if (null === $lesson || null === $course || null === $subject || null === $subjectUrlSlug || $subject->getSlug() !== $subjectUrlSlug->databaseSlug()) {
            throw $this->createNotFoundException();
        }
    }
}
