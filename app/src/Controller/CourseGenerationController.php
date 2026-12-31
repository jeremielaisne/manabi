<?php

namespace App\Controller;

use App\AI\CourseGeneration\CourseGenerationException;
use App\AI\CourseGeneration\CourseGenerationService;
use App\AI\CourseGeneration\GeneratedCourseFactory;
use App\AI\CourseGeneration\GenerationParameters;
use App\Form\CourseGenerationParametersType;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CourseGenerationController extends AbstractController
{
    #[Route('/admin/course-generation', name: 'app_course_generation', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        CourseGenerationService $generationService,
        GeneratedCourseFactory $courseFactory,
        LoggerInterface $logger,
    ): Response {
        $form = $this->createForm(CourseGenerationParametersType::class, new GenerationParameters());
        $form->handleRequest($request);
        $previewCourse = null;
        $generationError = null;

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $parameters = $form->getData();
                $generatedData = $generationService->generate($parameters);
                $previewCourse = $courseFactory->create($generatedData, $parameters);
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

        if (null !== $previewCourse) {
            return $this->render('course_generation/preview.html.twig', [
                'course' => $previewCourse,
            ]);
        }

        return $this->render('course_generation/index.html.twig', [
            'form' => $form,
            'generation_error' => $generationError,
        ]);
    }
}
