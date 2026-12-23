<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Messenger;

use App\Purchase\Application\Command\RegisterPurchaseCommand;
use App\Purchase\Application\Command\RegisterPurchaseHandler;
use App\Purchase\Application\Command\RegisterPurchaseResult;
use App\Purchase\Infrastructure\Persistence\Doctrine\ConcurrentEntityCreation;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The only command.bus handler for RegisterPurchaseCommand.
 *
 * When a concurrent request wins the race to create the same product or
 * customer, the failed flush rolls everything back and closes the
 * EntityManager. The operation is then re-run from scratch (find-or-create
 * included) on a fresh EntityManager: resetManager() re-initializes the lazy
 * EntityManager service that the repositories hold, so they see the new one.
 */
final class RetryingRegisterPurchaseHandler
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly RegisterPurchaseHandler $inner,
        private readonly ManagerRegistry $registry,
    ) {
    }

    public function __invoke(RegisterPurchaseCommand $command): RegisterPurchaseResult
    {
        for ($attempt = 1;; ++$attempt) {
            try {
                return ($this->inner)($command);
            } catch (ConcurrentEntityCreation $exception) {
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $exception;
                }

                $this->registry->resetManager();
            }
        }
    }
}
