<?php

namespace App\Controller;

use App\Entity\Course;
use App\Entity\Subject;
use App\Enum\SubjectUrlSlug;
use App\Factory\CourseFactory;
use App\Form\CourseCreateType;
use App\Form\CourseType;
use App\Repository\CourseRepository;
use App\Repository\SubjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/courses')]
final class CourseController extends AbstractController
{
    #[Route(name: 'app_course_index', methods: ['GET'])]
    public function index(Request $request, CourseRepository $courseRepository, SubjectRepository $subjectRepository): Response
    {
        $subjectId = $request->query->get('subject');
        $subject = null;
        if (null !== $subjectId) {
            $subject = ctype_digit($subjectId)
                ? $subjectRepository->find((int) $subjectId)
                : null;
            if (!$subject instanceof Subject) {
                throw $this->createNotFoundException();
            }
        }

        $courses = $subject instanceof Subject
            ? $courseRepository->findOrderedForSubject($subject)
            : $courseRepository->findAllOrdered();
        $subjectRouteSlugs = [];
        foreach ($courses as $course) {
            $subjectId = $course->getSubject()?->getId();
            $subjectUrlSlug = SubjectUrlSlug::fromDatabaseSlug($course->getSubject()?->getSlug());
            if (null !== $subjectId && null !== $subjectUrlSlug) {
                $subjectRouteSlugs[$subjectId] = $subjectUrlSlug->value;
            }
        }

        return $this->render('course/index.html.twig', [
            'courses' => $courses,
            'subject_route_slugs' => $subjectRouteSlugs,
            'subject' => $subject,
        ]);
    }

    #[Route('/new', name: 'app_course_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        CourseFactory $courseFactory,
        EntityManagerInterface $entityManager,
        SubjectRepository $subjectRepository,
        TranslatorInterface $translator,
    ): Response {
        $subjectId = $request->query->get('subject');
        $subject = is_string($subjectId) && ctype_digit($subjectId)
            ? $subjectRepository->find((int) $subjectId)
            : null;
        $form = $this->createForm(CourseCreateType::class, ['subject' => $subject]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{subject: Subject, title: string, description?: string|null} $data */
            $data = $form->getData();
            $course = $courseFactory->createOrReuse($data['subject'], $data['title']);
            if (null === $course->getId()) {
                $course->setDescription($data['description'] ?? null);
                $entityManager->persist($course);
                $entityManager->flush();
                $this->addFlash('success', $translator->trans('course.created', domain: 'messages'));
            } else {
                $this->addFlash('warning', $translator->trans('course.already_exists', domain: 'messages'));
            }

            return $this->redirectToRoute('app_course_index', ['subject' => $data['subject']->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('course/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_course_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Course $course, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(CourseType::class, $course);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_course_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('course/edit.html.twig', [
            'course' => $course,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_course_delete', methods: ['POST'])]
    public function delete(Request $request, Course $course, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        if ($this->isCsrfTokenValid('delete'.$course->getId(), $request->getPayload()->getString('_token'))) {
            if (!$course->getLessons()->isEmpty()) {
                $this->addFlash('warning', $translator->trans('flash.course_has_lessons', domain: 'messages'));

                return $this->redirectToRoute('app_course_index', [], Response::HTTP_SEE_OTHER);
            }

            $entityManager->remove($course);
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('flash.course_deleted', domain: 'messages'));
        }

        return $this->redirectToRoute('app_course_index', [], Response::HTTP_SEE_OTHER);
    }
}
