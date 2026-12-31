<?php

namespace App\Controller;

use App\AI\CourseGeneration\CourseGenerationException;
use App\AI\CourseGeneration\CourseGenerationService;
use App\AI\CourseGeneration\GenerationParameters;
use App\Form\CourseGenerationParametersType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CourseGenerationController extends AbstractController
{
    #[Route('/admin/course-generation', name: 'app_course_generation', methods: ['GET', 'POST'])]
    public function index(Request $request, CourseGenerationService $generationService): Response
    {
        $form = $this->createForm(CourseGenerationParametersType::class, new GenerationParameters());
        $form->handleRequest($request);
        $generatedCourse = null;
        $generationError = null;

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $generatedCourse = $generationService->generate($form->getData());
            } catch (CourseGenerationException) {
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
