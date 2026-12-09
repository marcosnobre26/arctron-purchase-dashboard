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
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function save(Purchase $purchase): void
    {
        try {
            $this->entityManager->persist($purchase);

            foreach ($purchase->items() as $item) {
                $this->entityManager->persist($item);
            }

            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new PurchaseAlreadyRegistered(sprintf('Purchase with reference code "%s" is already registered.', $purchase->referenceCode()->toString()), previous: $exception);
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
