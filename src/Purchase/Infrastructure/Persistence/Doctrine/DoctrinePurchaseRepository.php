<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Persistence\Doctrine;

use App\Purchase\Domain\Exception\PurchaseAlreadyRegistered;
use App\Purchase\Domain\Model\Purchase;
use App\Purchase\Domain\Model\PurchaseItem;
use App\Purchase\Domain\Repository\PurchaseRepository;
use App\Purchase\Domain\ValueObject\ReferenceCode;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrinePurchaseRepository implements PurchaseRepository
{
    private const REFERENCE_CODE_CONSTRAINT = 'uq_purchases_reference_code';

    /**
     * Unique constraints hit when a concurrent request created the same
     * product or customer first: the operation is safe to retry.
     */
    private const CONCURRENT_CREATION_CONSTRAINTS = [
        'uq_products_name',
        'uq_customers_email',
        'uq_customers_document',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function save(Purchase $purchase): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $this->entityManager->persist($purchase);

            foreach ($purchase->items() as $item) {
                $this->entityManager->persist($item);
            }

            $this->entityManager->flush();

            $connection->executeStatement(
                'UPDATE purchases SET gross_amount = ?, net_amount = ? WHERE id = ?',
                [
                    $purchase->grossAmount()->toDecimalString(),
                    $purchase->netAmount()->toDecimalString(),
                    $purchase->id()->toString(),
                ],
            );

            $connection->commit();
        } catch (UniqueConstraintViolationException $exception) {
            $connection->rollBack();
            $this->entityManager->clear();

            $constraint = $this->violatedConstraint($exception);

            if (self::REFERENCE_CODE_CONSTRAINT === $constraint) {
                throw new PurchaseAlreadyRegistered(sprintf('Purchase with reference code "%s" is already registered.', $purchase->referenceCode()->toString()), previous: $exception);
            }

            if (in_array($constraint, self::CONCURRENT_CREATION_CONSTRAINTS, true)) {
                throw new ConcurrentEntityCreation($constraint, $exception);
            }

            throw $exception;
        } catch (\Throwable $exception) {
            $connection->rollBack();
            $this->entityManager->clear();

            throw $exception;
        }
    }

    private function violatedConstraint(UniqueConstraintViolationException $exception): ?string
    {
        // PostgreSQL: duplicate key value violates unique constraint "uq_products_name"
        if (1 === preg_match('/unique constraint "([^"]+)"/', $exception->getMessage(), $matches)) {
            return $matches[1];
        }

        return null;
    }

    public function findByReferenceCode(ReferenceCode $code): ?Purchase
    {
        $purchase = $this->entityManager
            ->getRepository(Purchase::class)
            ->findOneBy(['referenceCode' => $code]);

        if (null === $purchase) {
            return null;
        }

        $items = $this->entityManager
            ->getRepository(PurchaseItem::class)
            ->findBy(['purchaseId' => $purchase->id()]);

        return Purchase::register(
            $purchase->id(),
            $purchase->referenceCode(),
            $purchase->customerId(),
            $purchase->purchasedAt(),
            $items,
            $purchase->discount(),
            $purchase->notes(),
        );
    }
}
