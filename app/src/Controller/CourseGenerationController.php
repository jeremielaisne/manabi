<?php

namespace App\Controller;

use App\AI\CourseGeneration\GenerationParameters;
use App\Form\CourseGenerationParametersType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CourseGenerationController extends AbstractController
{
    #[Route('/admin/course-generation', name: 'app_course_generation', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $form = $this->createForm(CourseGenerationParametersType::class, new GenerationParameters());
        $form->handleRequest($request);
        $parametersValid = $form->isSubmitted() && $form->isValid();

        return $this->render('course_generation/index.html.twig', [
            'form' => $form,
            'parameters_valid' => $parametersValid,
        ]);
    }
}
