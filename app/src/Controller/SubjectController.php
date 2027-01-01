<?php

namespace App\Controller;

use App\Entity\Subject;
use App\Enum\SubjectUrlSlug;
use App\Form\SubjectType;
use App\Repository\SubjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/subjects')]
final class SubjectController extends AbstractController
{
    #[Route(name: 'app_subject_index', methods: ['GET'])]
    public function index(SubjectRepository $subjectRepository): Response
    {
        $subjects = $subjectRepository->findAllOrdered();
        $subjectRouteSlugs = [];
        $subjectTranslationKeys = [];
        foreach ($subjects as $subject) {
            $id = $subject->getId();
            $subjectUrlSlug = SubjectUrlSlug::fromDatabaseSlug($subject->getSlug());
            if (null !== $id && null !== $subjectUrlSlug) {
                $subjectRouteSlugs[$id] = $subjectUrlSlug->value;
                $subjectTranslationKeys[$id] = $subjectUrlSlug->translationKey();
            }
        }

        return $this->render('subject/index.html.twig', [
            'subjects' => $subjects,
            'subject_route_slugs' => $subjectRouteSlugs,
            'subject_translation_keys' => $subjectTranslationKeys,
        ]);
    }

    #[Route('/new', name: 'app_subject_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $subject = new Subject();
        $form = $this->createForm(SubjectType::class, $subject);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($subject);
            $entityManager->flush();

            return $this->redirectToRoute('app_subject_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('subject/new.html.twig', [
            'subject' => $subject,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_subject_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Subject $subject, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(SubjectType::class, $subject);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_subject_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('subject/edit.html.twig', [
            'subject' => $subject,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_subject_delete', methods: ['POST'])]
    public function delete(Request $request, Subject $subject, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        if ($this->isCsrfTokenValid('delete'.$subject->getId(), $request->getPayload()->getString('_token'))) {
            if (!$subject->getCourses()->isEmpty()) {
                $this->addFlash('warning', $translator->trans('flash.subject_has_courses', domain: 'messages'));

                return $this->redirectToRoute('app_subject_index', [], Response::HTTP_SEE_OTHER);
            }

            $entityManager->remove($subject);
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('flash.subject_deleted', domain: 'messages'));
        }

        return $this->redirectToRoute('app_subject_index', [], Response::HTTP_SEE_OTHER);
    }
}
