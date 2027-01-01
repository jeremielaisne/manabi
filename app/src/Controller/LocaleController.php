<?php

namespace App\Controller;

use App\Enum\InterfaceLocale;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class LocaleController extends AbstractController
{
    #[Route('/locale', name: 'app_locale_switch', methods: ['POST'])]
    public function switch(Request $request, TranslatorInterface $translator): Response
    {
        $payload = $request->getPayload();
        if (!$this->isCsrfTokenValid('locale-switch', $payload->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $locale = $payload->getString('locale');
        if (null === InterfaceLocale::tryFrom($locale)) {
            throw new BadRequestHttpException($translator->trans('locale.invalid', domain: 'messages'));
        }

        $returnTo = $payload->getString('return_to', '/');
        if (
            !str_starts_with($returnTo, '/')
            || str_starts_with($returnTo, '//')
            || str_contains($returnTo, '\\')
            || str_contains($returnTo, "\r")
            || str_contains($returnTo, "\n")
        ) {
            throw new BadRequestHttpException($translator->trans('locale.invalid', domain: 'messages'));
        }

        $request->getSession()->set('_locale', $locale);

        return $this->redirect($returnTo, Response::HTTP_SEE_OTHER);
    }
}
