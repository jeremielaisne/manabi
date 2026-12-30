<?php

namespace App\Controller;

use App\Entity\Exercise;
use App\Form\ExerciseType;
use App\Repository\ExerciseRepository;
use App\Repository\LessonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/exercise')]
final class ExerciseController extends AbstractController
{
    #[Route(name: 'app_exercise_index', methods: ['GET'])]
    public function index(ExerciseRepository $exerciseRepository): Response
    {
        return $this->render('exercise/index.html.twig', [
            'exercises' => $exerciseRepository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'app_exercise_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, LessonRepository $lessonRepository): Response
    {
        $exercise = new Exercise();

        $lessonId = $request->query->get('lesson');

        if (!is_string($lessonId) || '' === trim($lessonId)) {
            throw new BadRequestHttpException('Le paramètre « lesson » est obligatoire.');
        }

        $lesson = $lessonRepository->find($lessonId);

        if (!$lesson) {
            throw $this->createNotFoundException('Leçon introuvable.');
        }

        $exercise->setLesson($lesson);

        $form = $this->createForm(ExerciseType::class, $exercise);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($exercise);
            $entityManager->flush();

            return $this->redirectToRoute('app_lesson_show', [
                'id' => $exercise->getLesson()->getId(),
            ], Response::HTTP_SEE_OTHER);
        }

        return $this->render('exercise/new.html.twig', [
            'exercise' => $exercise,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_exercise_show', methods: ['GET'])]
    public function show(Exercise $exercise): Response
    {
        return $this->render('exercise/show.html.twig', [
            'exercise' => $exercise,
        ]);
    }

    #[Route('/{id}/check', name: 'app_exercise_check', methods: ['POST'])]
    public function check(Request $request, Exercise $exercise): JsonResponse
    {
        $payload = $request->getPayload();

        if (!$this->isCsrfTokenValid('exercise-check'.$exercise->getId(), $payload->getString('_token'))) {
            return $this->json([
                'message' => 'La vérification de sécurité a échoué. Recharge la page et réessaie.',
            ], Response::HTTP_FORBIDDEN);
        }

        $answer = trim($payload->getString('answer'));

        if ('' === $answer) {
            return $this->json([
                'message' => 'Sélectionne une réponse avant de vérifier.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $answerIsAnAvailableChoice = in_array($answer, $exercise->getChoices(), true);
        $isCorrect = $answerIsAnAvailableChoice && in_array($answer, $exercise->getCorrectAnswer(), true);

        $result = [
            'correct' => $isCorrect,
            'message' => $isCorrect
                ? 'Bonne réponse ! 🎉'
                : 'Ce n’est pas la bonne réponse. Réessaie !',
        ];

        if ($isCorrect && null !== $exercise->getExplanation() && '' !== trim($exercise->getExplanation())) {
            $result['explanation'] = $exercise->getExplanation();
        }

        return $this->json($result);
    }

    #[Route('/{id}/edit', name: 'app_exercise_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Exercise $exercise, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(ExerciseType::class, $exercise);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_exercise_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('exercise/edit.html.twig', [
            'exercise' => $exercise,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_exercise_delete', methods: ['POST'])]
    public function delete(Request $request, Exercise $exercise, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$exercise->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($exercise);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_exercise_index', [], Response::HTTP_SEE_OTHER);
    }
}
