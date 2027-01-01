<?php

namespace App\Controller;

use App\Entity\Course;
use App\Enum\SubjectUrlSlug;
use App\Form\CourseType;
use App\Repository\CourseRepository;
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
    public function index(CourseRepository $courseRepository): Response
    {
        $courses = $courseRepository->findAllOrdered();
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
