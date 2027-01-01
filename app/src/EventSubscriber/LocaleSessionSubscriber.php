<?php

namespace App\EventSubscriber;

use App\Enum\InterfaceLocale;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class LocaleSessionSubscriber implements EventSubscriberInterface
{
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if ($request->attributes->has('_locale') || !$request->hasSession()) {
            return;
        }

        $locale = InterfaceLocale::tryFrom($request->getSession()->get('_locale', ''));
        if (null !== $locale) {
            $request->setLocale($locale->value);
        }
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 20],
        ];
    }
}
