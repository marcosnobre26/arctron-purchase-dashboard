<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Http;

use App\Purchase\Domain\Exception\DomainException;
use App\Purchase\Domain\Exception\PurchaseAlreadyRegistered;
use App\Purchase\Domain\Exception\PurchaseReferencesUnknownEntity;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Exception\WrappedExceptionsInterface;

final class DomainExceptionListener implements EventSubscriberInterface
{
    /**
     * Stable, public error codes. Decoupled from PHP class names on purpose:
     * renaming a class must not change the HTTP contract.
     *
     * @var array<class-string<DomainException>, array{0: string, 1: int, 2: string}>
     */
    private const ERROR_MAP = [
        PurchaseAlreadyRegistered::class => [
            'purchase_already_registered',
            Response::HTTP_CONFLICT,
            'A purchase with this reference code is already registered.',
        ],
        PurchaseReferencesUnknownEntity::class => [
            'purchase_references_unknown_entity',
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'The purchase references an entity that does not exist.',
        ],
    ];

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

            // getWrappedExceptions() keys the array by handler name, so fetch
            // the first value without assuming a numeric index.
            $exception = reset($exceptions);
        }

        if (!$exception instanceof DomainException) {
            return;
        }

        foreach (self::ERROR_MAP as $class => [$code, $status, $message]) {
            if ($exception instanceof $class) {
                $this->respond($event, $code, $message, $status);

                return;
            }
        }

        $this->respond($event, 'invalid_domain_state', $exception->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function respond(ExceptionEvent $event, string $code, string $message, int $status): void
    {
        $event->setResponse(new JsonResponse([
            'error' => $code,
            'message' => $message,
        ], $status));
        $event->stopPropagation();
    }
}
