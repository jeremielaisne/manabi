<?php

namespace App\Controller;

use App\AI\CourseGeneration\CourseGenerationException;
use App\AI\CourseGeneration\CourseGenerationService;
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
    public function index(Request $request, CourseGenerationService $generationService, LoggerInterface $logger): Response
    {
        $form = $this->createForm(CourseGenerationParametersType::class, new GenerationParameters());
        $form->handleRequest($request);
        $generatedCourse = null;
        $generationError = null;

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $generatedCourse = $generationService->generate($form->getData());
            } catch (CourseGenerationException $exception) {
                $context = [
                    'category' => $exception->category,
                    'exception_class' => $exception::class,
                ];
                if (null !== $exception->httpStatus) {
                    $context['http_status'] = $exception->httpStatus;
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
            'generated_course' => $generatedCourse,
            'generation_error' => $generationError,
        ]);
    }
}
