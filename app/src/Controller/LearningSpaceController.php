<?php

namespace App\Controller;

use App\Entity\Subject;
use App\Repository\CourseRepository;
use App\Repository\SubjectRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LearningSpaceController extends AbstractController
{
    private const SUBJECT_NAMES = [
        'anglais' => 'Anglais',
        'japonais' => 'Japonais',
        'echecs' => 'Échecs',
        'solfege' => 'Solfège',
    ];

    #[Route(
        '/mes-cours/{slug}',
        name: 'app_learning_space_courses',
        methods: ['GET'],
        requirements: ['slug' => 'anglais|japonais|echecs|solfege']
    )]
    public function courses(
        string $slug,
        SubjectRepository $subjectRepository,
        CourseRepository $courseRepository,
    ): Response {
        $subjectName = self::SUBJECT_NAMES[$slug] ?? throw $this->createNotFoundException();
        $subject = $subjectRepository->findOneBy(['slug' => $slug]);

        return $this->render('learning_space/courses.html.twig', [
            'subject' => $subject,
            'subject_name' => $subjectName,
            'subject_slug' => $slug,
            'courses' => $subject instanceof Subject ? $courseRepository->findOrderedForSubject($subject) : [],
        ]);
    }
}
