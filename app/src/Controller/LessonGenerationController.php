<?php

namespace App\Controller;

use App\AI\ContentGenerationException;
use App\AI\LessonGeneration\GeneratedLessonFactory;
use App\AI\LessonGeneration\GeneratedLessonJsonValidator;
use App\AI\LessonGeneration\LessonGenerationContract;
use App\AI\LessonGeneration\LessonGenerationParameters;
use App\AI\LessonGeneration\LessonGenerationService;
use App\Entity\Course;
use App\Entity\Subject;
use App\Enum\ContentGenerationErrorCategory;
use App\Enum\GenerationLevel;
use App\Enum\SubjectUrlSlug;
use App\Form\GeneratedLessonEditType;
use App\Form\LessonGenerationParametersType;
use App\Repository\CourseRepository;
use App\Repository\SubjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @phpstan-import-type GeneratedLessonData from LessonGenerationContract */
final class LessonGenerationController extends AbstractController
{
    private const PREVIEW_DRAFT_KEY = 'lesson_generation.preview';

    #[Route('/admin/lesson-generation', name: 'app_lesson_generation', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        LessonGenerationService $generationService,
        LoggerInterface $logger,
        TranslatorInterface $translator,
    ): Response {
        $form = $this->createForm(LessonGenerationParametersType::class, new LessonGenerationParameters());
        $form->handleRequest($request);
        $generationError = null;

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $parameters = $form->getData();
                $generatedData = $generationService->generate($parameters);
                $subjectId = $parameters->subject?->getId();
                if (null === $subjectId) {
                    throw new \LogicException('The generated lesson subject must be a persisted entity.');
                }

                $request->getSession()->set(self::PREVIEW_DRAFT_KEY, [
                    'subject_id' => $subjectId,
                    'theme' => $parameters->theme,
                    'level' => $parameters->level?->value,
                    'data' => $generatedData,
                ]);

                return $this->redirectToRoute('app_lesson_generation_preview');
            } catch (ContentGenerationException $exception) {
                $context = [
                    'category' => $exception->category->value,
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

                $logger->error('La génération de leçon a échoué.', $context + ['technical_message' => $exception->getMessage()]);
                $generationError = ContentGenerationErrorCategory::DailyLimitReached === $exception->category
                    ? $exception->getMessage()
                    : $translator->trans('lesson_generation.error.generic', domain: 'messages');
            } catch (\Throwable $exception) {
                $logger->error('La génération de leçon a échoué de manière inattendue.', [
                    'category' => ContentGenerationErrorCategory::Unexpected->value,
                    'exception_class' => $exception::class,
                ]);
                $generationError = $translator->trans('lesson_generation.error.generic', domain: 'messages');
            }
        }

        return $this->render('lesson_generation/index.html.twig', [
            'form' => $form,
            'generation_error' => $generationError,
        ]);
    }

    #[Route('/admin/lesson-generation/preview', name: 'app_lesson_generation_preview', methods: ['GET', 'POST'])]
    public function preview(
        Request $request,
        SubjectRepository $subjectRepository,
        CourseRepository $courseRepository,
        GeneratedLessonFactory $lessonFactory,
        GeneratedLessonJsonValidator $jsonValidator,
        EntityManagerInterface $entityManager,
        ValidatorInterface $validator,
        TranslatorInterface $translator,
    ): Response {
        $draft = $request->getSession()->get(self::PREVIEW_DRAFT_KEY);
        if (
            !is_array($draft)
            || !is_int($draft['subject_id'] ?? null)
            || !is_string($draft['theme'] ?? null)
            || !is_string($draft['level'] ?? null)
            || !is_array($draft['data'] ?? null)
        ) {
            return $this->discardPreviewDraft($request, $translator);
        }

        $level = GenerationLevel::tryFrom($draft['level']);
        if (null === $level) {
            return $this->discardPreviewDraft($request, $translator);
        }

        $subject = $subjectRepository->find($draft['subject_id']);
        if (!$subject instanceof Subject) {
            return $this->discardPreviewDraft($request, $translator);
        }

        $parameters = new LessonGenerationParameters($subject, $draft['theme'], $level);
        if (count($validator->validate($parameters)) > 0) {
            return $this->discardPreviewDraft($request, $translator);
        }

        try {
            $data = $jsonValidator->validate(
                json_encode($draft['data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
            );
        } catch (\JsonException|\InvalidArgumentException) {
            return $this->discardPreviewDraft($request, $translator);
        }

        $courses = $courseRepository->findOrderedForSubject($subject);
        $selectedCourse = $this->draftCourse($draft, $courses);
        $editForm = $this->createForm(
            GeneratedLessonEditType::class,
            $this->toEditFormData($data['lesson'], $selectedCourse),
            ['courses' => $courses]
        );
        $editForm->handleRequest($request);
        $statusCode = Response::HTTP_OK;

        if ($editForm->isSubmitted()) {
            if ($editForm->isValid()) {
                /** @var array<string, mixed> $editData */
                $editData = $editForm->getData();

                try {
                    $editedData = $jsonValidator->validate(
                        $this->encodeEditedData($editData)
                    );

                    $saveButton = $editForm->get('save');
                    if ($saveButton instanceof SubmitButton && $saveButton->isClicked()) {
                        $course = $this->targetCourse($subject, $courses, $editData, $translator);
                        if (null === $course) {
                            $editForm->get('course')->addError(new FormError(
                                $translator->trans('lesson_generation.course_required', domain: 'messages')
                            ));
                            $statusCode = Response::HTTP_UNPROCESSABLE_ENTITY;
                        } else {
                            if (null === $course->getId()) {
                                $entityManager->persist($course);
                            }

                            $lesson = $lessonFactory->create($editedData['lesson'], $course);
                            $entityManager->persist($lesson);
                            $entityManager->flush();
                            $request->getSession()->remove(self::PREVIEW_DRAFT_KEY);
                            $this->addFlash('success', $translator->trans('lesson_generation.saved', domain: 'messages'));

                            $subjectUrlSlug = SubjectUrlSlug::fromDatabaseSlug($subject->getSlug());
                            if (null === $subjectUrlSlug) {
                                return $this->redirectToRoute('app_lesson_index', [], Response::HTTP_SEE_OTHER);
                            }

                            return $this->redirectToRoute('app_lesson_show', [
                                'subjectSlug' => $subjectUrlSlug->value,
                                'id' => $lesson->getId(),
                            ], Response::HTTP_SEE_OTHER);
                        }
                    } else {
                        $draft['data'] = $editedData;
                        $draftCourse = $editData['course'] ?? null;
                        if ($draftCourse instanceof Course && null !== $draftCourse->getId()) {
                            $draft['course_id'] = $draftCourse->getId();
                        } else {
                            unset($draft['course_id']);
                        }
                        $request->getSession()->set(self::PREVIEW_DRAFT_KEY, $draft);

                        return $this->redirectToRoute('app_lesson_generation_preview');
                    }
                } catch (\JsonException) {
                    $editForm->addError(new FormError($translator->trans('lesson_generation.error.unencodable_content', domain: 'messages')));
                    $statusCode = Response::HTTP_UNPROCESSABLE_ENTITY;
                } catch (\InvalidArgumentException $exception) {
                    $editForm->addError(new FormError($exception->getMessage()));
                    $statusCode = Response::HTTP_UNPROCESSABLE_ENTITY;
                }
            } else {
                $statusCode = Response::HTTP_UNPROCESSABLE_ENTITY;
            }
        }

        $subjectUrlSlug = SubjectUrlSlug::fromDatabaseSlug($subject->getSlug());

        return $this->render('lesson_generation/preview.html.twig', [
            'subject' => $subject,
            'subject_name' => null !== $subjectUrlSlug
                ? $translator->trans($subjectUrlSlug->translationKey(), domain: 'messages')
                : $subject->getName(),
            'courses' => $courses,
            'form' => $editForm,
        ], new Response(status: $statusCode));
    }

    private function discardPreviewDraft(Request $request, TranslatorInterface $translator): Response
    {
        $request->getSession()->remove(self::PREVIEW_DRAFT_KEY);
        $this->addFlash('warning', $translator->trans('lesson_generation.preview_expired', domain: 'messages'));

        return $this->redirectToRoute('app_lesson_generation');
    }

    /**
     * @param GeneratedLessonData $data
     *
     * @return array<string, mixed>
     */
    private function toEditFormData(array $data, ?Course $selectedCourse): array
    {
        return [
            'title' => $data['title'],
            'introduction' => $data['introduction'],
            'content' => $data['content'],
            'examples' => $data['examples'],
            'summary' => $data['summary'],
            'course' => $selectedCourse,
        ];
    }

    /**
     * @param array<string, mixed> $editData
     */
    private function encodeEditedData(array $editData): string
    {
        return json_encode([
            'lesson' => [
                'title' => $editData['title'] ?? null,
                'introduction' => $editData['introduction'] ?? null,
                'content' => $editData['content'] ?? null,
                'examples' => $editData['examples'] ?? null,
                'summary' => $editData['summary'] ?? null,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param list<Course>         $courses
     * @param array<string, mixed> $editData
     */
    private function targetCourse(Subject $subject, array $courses, array $editData, TranslatorInterface $translator): ?Course
    {
        if (1 === count($courses)) {
            return $courses[0];
        }

        if (count($courses) > 1) {
            $course = $editData['course'] ?? null;

            return $course instanceof Course && $course->getSubject() === $subject ? $course : null;
        }

        $subjectName = $subject->getName();
        $subjectSlug = $subject->getSlug();
        if (null === $subjectName || null === $subjectSlug) {
            throw new \LogicException('A persisted subject must have a name and slug.');
        }

        $course = (new Course())
            ->setTitle($translator->trans('lesson_generation.generated_course_title', domain: 'messages'))
            ->setSlug('generated-lessons-'.$subjectSlug)
            ->setPosition(1);
        $course->setSubject($subject);

        return $course;
    }

    /**
     * @param array<string, mixed> $draft
     * @param list<Course>         $courses
     */
    private function draftCourse(array $draft, array $courses): ?Course
    {
        $courseId = $draft['course_id'] ?? null;
        if (!is_int($courseId)) {
            return null;
        }

        foreach ($courses as $course) {
            if ($course->getId() === $courseId) {
                return $course;
            }
        }

        return null;
    }
}
