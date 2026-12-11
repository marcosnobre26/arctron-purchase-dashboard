<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Http;

use App\Purchase\Domain\Exception\DomainException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Exception\WrappedExceptionsInterface;

final class DomainExceptionListener implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => 'onKernelException'];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if ($exception instanceof WrappedExceptionsInterface) {
            $exceptions = $exception->getWrappedExceptions(DomainException::class, true);
            if ([] === $exceptions) {
                return;
            }

            $exception = reset($exceptions);
        }

        if (!$exception instanceof DomainException) {
            return;
        }

        $event->setResponse(new JsonResponse([
            'error' => 'invalid_domain_state',
            'message' => $exception->getMessage(),
        ], Response::HTTP_UNPROCESSABLE_ENTITY));
        $event->stopPropagation();
    }
}
