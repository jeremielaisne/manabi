<?php

namespace App\Controller;

use App\Entity\Course;
use App\Entity\Lesson;
use App\Entity\Subject;
use App\Repository\LessonRepository;
use App\Repository\SubjectRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class LearningSpaceController extends AbstractController
{
    #[Route(
        '/courses/{slug}',
        name: 'app_learning_space_lessons',
        methods: ['GET']
    )]
    public function lessons(
        string $slug,
        SubjectRepository $subjectRepository,
        LessonRepository $lessonRepository,
        TranslatorInterface $translator,
    ): Response {
        $subject = $subjectRepository->findOneBy(['slug' => $slug]);
        if (!$subject instanceof Subject && 'echecs' !== $slug) {
            throw $this->createNotFoundException();
        }

        $subjectName = $subject instanceof Subject ? $subject->getName() ?? throw new \LogicException('A persisted subject must have a name.') : $translator->trans('navigation.chess', domain: 'messages');
        /** @var array<int, array{title: string, lessons: list<Lesson>}> $categories */
        $categories = [];

        if ($subject instanceof Subject) {
            foreach ($lessonRepository->findOrderedForSubject($subject) as $lesson) {
                $course = $lesson->getCourse();
                if (!$course instanceof Course || null === $course->getId() || null === $course->getTitle()) {
                    throw new \LogicException('A persisted lesson must belong to a persisted course.');
                }

                $categories[$course->getId()] ??= [
                    'title' => $course->getTitle(),
                    'lessons' => [],
                ];
                $categories[$course->getId()]['lessons'][] = $lesson;
            }
        }

        return $this->render('learning_space/lessons.html.twig', [
            'subject' => $subject,
            'subject_name' => $subjectName,
            'subject_slug' => $slug,
            'categories' => array_values($categories),
        ]);
    }
}
