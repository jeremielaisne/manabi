<?php

namespace App\Controller;

use App\Entity\Course;
use App\Entity\Lesson;
use App\Entity\Subject;
use App\Enum\SubjectUrlSlug;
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
        $subjectUrlSlug = SubjectUrlSlug::tryFrom($slug);
        if (null === $subjectUrlSlug) {
            throw $this->createNotFoundException();
        }

        $subject = $subjectRepository->findOneBy(['slug' => $subjectUrlSlug->databaseSlug()]);
        if (!$subject instanceof Subject && SubjectUrlSlug::Chess !== $subjectUrlSlug) {
            throw $this->createNotFoundException();
        }

        $subjectName = $translator->trans($subjectUrlSlug->translationKey(), domain: 'messages');
        $subjectDomainName = $translator->trans($subjectUrlSlug->learningDomainTranslationKey(), domain: 'messages');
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
            'subject_domain_name' => $subjectDomainName,
            'subject_route_slug' => $subjectUrlSlug->value,
            'categories' => array_values($categories),
        ]);
    }
}
