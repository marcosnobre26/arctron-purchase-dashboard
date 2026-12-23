<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Persistence\Doctrine;

/**
 * Another request created the same product or customer between our
 * find-or-create lookup and our flush (uq_products_name, uq_customers_email,
 * uq_customers_document). Nothing was written: the whole operation can be
 * retried with a fresh EntityManager, and the lookup will then find the row.
 *
 * Deliberately NOT a DomainException: it is not the client's fault, so the
 * DomainExceptionListener must not turn it into a 422.
 */
final class ConcurrentEntityCreation extends \RuntimeException
{
    public function __construct(
        public readonly string $constraint,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(sprintf('Concurrent creation hit unique constraint "%s".', $constraint), 0, $previous);
    }
}
