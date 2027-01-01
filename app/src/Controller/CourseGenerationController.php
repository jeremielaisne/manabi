<?php

namespace App\Controller;

use App\AI\CourseGeneration\CourseGenerationException;
use App\AI\CourseGeneration\CourseGenerationService;
use App\AI\CourseGeneration\GeneratedCourseFactory;
use App\AI\CourseGeneration\GeneratedCourseJsonValidator;
use App\AI\CourseGeneration\GenerationContract;
use App\AI\CourseGeneration\GenerationParameters;
use App\Entity\Subject;
use App\Form\CourseGenerationParametersType;
use App\Form\GeneratedCourseEditType;
use App\Repository\SubjectRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** @phpstan-import-type GeneratedCourseData from GenerationContract */
final class CourseGenerationController extends AbstractController
{
    private const PREVIEW_DRAFT_KEY = 'course_generation.preview';

    #[Route('/admin/course-generation', name: 'app_course_generation', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        CourseGenerationService $generationService,
        LoggerInterface $logger,
    ): Response {
        $form = $this->createForm(CourseGenerationParametersType::class, new GenerationParameters());
        $form->handleRequest($request);
        $generationError = null;

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $parameters = $form->getData();
                $generatedData = $generationService->generate($parameters);
                $subjectId = $parameters->subject?->getId();
                if (null === $subjectId) {
                    throw new \LogicException('The generated course subject must be a persisted entity.');
                }

                $request->getSession()->set(self::PREVIEW_DRAFT_KEY, [
                    'subject_id' => $subjectId,
                    'theme' => $parameters->theme,
                    'level' => $parameters->level,
                    'lesson_count' => $parameters->lessonCount,
                    'exercises_per_lesson' => $parameters->exercisesPerLesson,
                    'data' => $generatedData,
                ]);

                return $this->redirectToRoute('app_course_generation_preview');
            } catch (CourseGenerationException $exception) {
                $context = [
                    'category' => $exception->category,
                    'exception_class' => $exception::class,
                ];
                if (null !== $exception->httpStatus) {
                    $context['http_status'] = $exception->httpStatus;
                }
                if (null !== $exception->providerErrorStatus) {
                    $context['provider_error_status'] = $exception->providerErrorStatus;
                }
                if (null !== $exception->providerErrorCode) {
                    $context['provider_error_code'] = $exception->providerErrorCode;
                }
                if (null !== $exception->jsonDecodeFailure) {
                    $context['json_decode_failure'] = $exception->jsonDecodeFailure;
                }
                if (null !== $exception->jsonErrorCode) {
                    $context['json_error_code'] = $exception->jsonErrorCode;
                }
                if (null !== $exception->getPrevious()) {
                    $context['previous_exception_class'] = $exception->getPrevious()::class;
                }

                $logger->error('La génération de cours a échoué.', $context + ['technical_message' => $exception->getMessage()]);
                $generationError = 'La génération a échoué. Vérifiez la configuration du fournisseur ou réessayez plus tard.';
            } catch (\Throwable $exception) {
                $logger->error('La génération de cours a échoué de manière inattendue.', [
                    'category' => CourseGenerationException::CATEGORY_UNEXPECTED,
                    'exception_class' => $exception::class,
                ]);
                $generationError = 'La génération a échoué. Vérifiez la configuration du fournisseur ou réessayez plus tard.';
            }
        }

        return $this->render('course_generation/index.html.twig', [
            'form' => $form,
            'generation_error' => $generationError,
        ]);
    }

    #[Route('/admin/course-generation/preview', name: 'app_course_generation_preview', methods: ['GET', 'POST'])]
    public function preview(
        Request $request,
        SubjectRepository $subjectRepository,
        GeneratedCourseFactory $courseFactory,
        GeneratedCourseJsonValidator $jsonValidator,
        ValidatorInterface $validator,
    ): Response {
        $draft = $request->getSession()->get(self::PREVIEW_DRAFT_KEY);
        if (
            !is_array($draft)
            || !is_int($draft['subject_id'] ?? null)
            || !is_string($draft['theme'] ?? null)
            || !is_string($draft['level'] ?? null)
            || !is_int($draft['lesson_count'] ?? null)
            || !is_int($draft['exercises_per_lesson'] ?? null)
            || !is_array($draft['data'] ?? null)
        ) {
            return $this->discardPreviewDraft($request);
        }

        $subject = $subjectRepository->find($draft['subject_id']);
        if (!$subject instanceof Subject) {
            return $this->discardPreviewDraft($request);
        }

        $parameters = new GenerationParameters(
            $subject,
            $draft['theme'],
            $draft['level'],
            $draft['lesson_count'],
            $draft['exercises_per_lesson']
        );
        if (count($validator->validate($parameters)) > 0) {
            return $this->discardPreviewDraft($request);
        }

        try {
            $data = $jsonValidator->validate(
                json_encode($draft['data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                $parameters
            );
        } catch (\JsonException|\InvalidArgumentException) {
            return $this->discardPreviewDraft($request);
        }

        $editForm = $this->createForm(GeneratedCourseEditType::class, $this->toEditFormData($data));
        $editForm->handleRequest($request);
        $statusCode = Response::HTTP_OK;

        if ($editForm->isSubmitted()) {
            if ($editForm->isValid()) {
                /** @var array<string, mixed> $editData */
                $editData = $editForm->getData();

                try {
                    $editedJson = $this->encodeEditedData($editData, $data);
                    $data = $jsonValidator->validate($editedJson, $parameters);
                    $draft['data'] = $data;
                    $request->getSession()->set(self::PREVIEW_DRAFT_KEY, $draft);

                    return $this->redirectToRoute('app_course_generation_preview');
                } catch (\JsonException) {
                    $editForm->addError(new FormError('Le contenu contient des caractères qui ne peuvent pas être traités.'));
                } catch (\InvalidArgumentException $exception) {
                    $editForm->addError(new FormError($exception->getMessage()));
                }
            }

            $statusCode = Response::HTTP_UNPROCESSABLE_ENTITY;
        }

        return $this->render('course_generation/preview.html.twig', [
            'course' => $courseFactory->create($data, $parameters),
            'form' => $editForm,
        ], new Response(status: $statusCode));
    }

    private function discardPreviewDraft(Request $request): Response
    {
        $request->getSession()->remove(self::PREVIEW_DRAFT_KEY);
        $this->addFlash('warning', 'Cette prévisualisation n’est plus disponible. Générez à nouveau le cours pour la modifier.');

        return $this->redirectToRoute('app_course_generation');
    }

    /**
     * @param GeneratedCourseData $data
     *
     * @return array<string, mixed>
     */
    private function toEditFormData(array $data): array
    {
        $lessons = [];
        foreach ($data['lessons'] as $lesson) {
            $exercises = [];
            foreach ($lesson['exercises'] as $exercise) {
                $exercises[] = [
                    'title' => $exercise['title'],
                    'instruction' => $exercise['instruction'],
                    'question' => $exercise['question'],
                    'choices' => $exercise['choices'],
                    'correctAnswer' => $exercise['correctAnswer'][0],
                    'explanation' => $exercise['explanation'],
                ];
            }

            $lessons[] = [
                'title' => $lesson['title'],
                'introduction' => $lesson['introduction'],
                'content' => $lesson['content'],
                'examples' => $lesson['examples'],
                'summary' => $lesson['summary'],
                'exercises' => $exercises,
            ];
        }

        return [
            'title' => $data['course']['title'],
            'description' => $data['course']['description'],
            'lessons' => $lessons,
        ];
    }

    /**
     * @param array<string, mixed> $editData
     * @param GeneratedCourseData  $originalData
     */
    private function encodeEditedData(array $editData, array $originalData): string
    {
        $editedLessons = $editData['lessons'] ?? null;
        if (!is_array($editedLessons) || !array_is_list($editedLessons) || count($editedLessons) !== count($originalData['lessons'])) {
            throw new \InvalidArgumentException('Le nombre de leçons ne peut pas être modifié dans la prévisualisation.');
        }

        $lessons = [];
        foreach ($editedLessons as $lessonIndex => $lesson) {
            if (!is_array($lesson)) {
                throw new \InvalidArgumentException('Les données d’une leçon sont invalides.');
            }

            $editedExercises = $lesson['exercises'] ?? null;
            $originalLesson = $originalData['lessons'][$lessonIndex];
            if (!is_array($editedExercises) || !array_is_list($editedExercises) || count($editedExercises) !== count($originalLesson['exercises'])) {
                throw new \InvalidArgumentException('Le nombre d’exercices ne peut pas être modifié dans la prévisualisation.');
            }

            $exercises = [];
            foreach ($editedExercises as $exerciseIndex => $exercise) {
                if (!is_array($exercise)) {
                    throw new \InvalidArgumentException('Les données d’un exercice sont invalides.');
                }

                $choices = $exercise['choices'] ?? null;
                if (!is_array($choices) || !array_is_list($choices)) {
                    throw new \InvalidArgumentException('Les choix de réponses doivent rester une liste.');
                }

                $originalExercise = $originalLesson['exercises'][$exerciseIndex];
                $exercises[] = [
                    'title' => $exercise['title'] ?? null,
                    'type' => $originalExercise['type'],
                    'instruction' => $exercise['instruction'] ?? null,
                    'question' => $exercise['question'] ?? null,
                    'choices' => $choices,
                    'correctAnswer' => [$exercise['correctAnswer'] ?? null],
                    'explanation' => $exercise['explanation'] ?? null,
                    'position' => $originalExercise['position'],
                ];
            }

            $lessons[] = [
                'title' => $lesson['title'] ?? null,
                'introduction' => $lesson['introduction'] ?? null,
                'content' => $lesson['content'] ?? null,
                'examples' => $lesson['examples'] ?? null,
                'summary' => $lesson['summary'] ?? null,
                'position' => $originalLesson['position'],
                'exercises' => $exercises,
            ];
        }

        return json_encode([
            'course' => [
                'title' => $editData['title'] ?? null,
                'description' => $editData['description'] ?? null,
            ],
            'lessons' => $lessons,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
