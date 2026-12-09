<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Persistence\Doctrine;

use App\Purchase\Domain\Exception\PurchaseAlreadyRegistered;
use App\Purchase\Domain\Exception\PurchaseReferencesUnknownEntity;
use App\Purchase\Domain\Model\Purchase;
use App\Purchase\Domain\Model\PurchaseItem;
use App\Purchase\Domain\Repository\PurchaseRepository;
use App\Purchase\Domain\ValueObject\ReferenceCode;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrinePurchaseRepository implements PurchaseRepository
{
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

            foreach ($purchase->items() as $item) {
                $connection->executeStatement(
                    'UPDATE purchase_items SET line_total = ? WHERE id = ?',
                    [
                        $item->lineTotal()->toDecimalString(),
                        $item->id()->toString(),
                    ],
                );
            }

            $connection->commit();
        } catch (UniqueConstraintViolationException $exception) {
            $connection->rollBack();
            $this->entityManager->clear();

            throw new PurchaseAlreadyRegistered(sprintf('Purchase with reference code "%s" is already registered.', $purchase->referenceCode()->toString()), previous: $exception);
        } catch (ForeignKeyConstraintViolationException $exception) {
            $connection->rollBack();
            $this->entityManager->clear();

            throw new PurchaseReferencesUnknownEntity('The purchase references an entity that does not exist.', previous: $exception);
        } catch (\Throwable $exception) {
            $connection->rollBack();
            $this->entityManager->clear();

            throw $exception;
        }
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
